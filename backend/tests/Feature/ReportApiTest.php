<?php

namespace Tests\Feature;

use App\Models\GeographicZone;
use App\Models\ReportAttachment;
use App\Models\ReportEvent;
use App\Models\TestServer;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserReport;
use App\Modules\Reports\ReportEventWriter;
use App\Modules\Reports\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
        Storage::fake('local');
        ReportEventWriter::$failNextInsert = false;
        ReportService::$failNextPut = false;
    }

    public function test_subscriber_can_create_manual_report_and_system_moves_it_to_qualification(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Le Wi-Fi du salon semble faible depuis hier.',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'en_attente_de_qualification')
            ->assertJsonPath('data.disclaimer', 'Déclaration de l\'abonné. Ce n\'est pas une panne confirmée de Moov Africa.')
            ->assertJsonPath('data.zone_assignment', 'affecte');

        $this->assertDatabaseHas('report_events', ['event_type' => 'created']);
        $this->assertDatabaseHas('notifications', ['type' => 'report_created', 'user_id' => $user->id]);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('incident_reports', 0);
    }

    public function test_report_from_diagnosis_prefills_snapshot_without_confirming_a_fault(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $sessionId = $this->completeSession($user, wifiDegraded: true);

        $response = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Je souhaite signaler ce resultat de test.',
            'test_session_id' => $sessionId,
        ])->assertCreated();

        $this->assertNotNull($response->json('data.diagnosis_snapshot'));
        $this->assertSame('wifi', $response->json('data.suggested_category'));
        $this->assertStringNotContainsString('fibre coupée', json_encode($response->json('data'), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('panne détectée', json_encode($response->json('data'), JSON_UNESCAPED_UNICODE));
    }

    public function test_missing_zone_creates_unassigned_report_visible_only_to_global_role(): void
    {
        $user = $this->subscriber(withZone: false);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Probleme declare sans zone de profil.',
        ])->assertCreated()
            ->assertJsonPath('data.zone_assignment', 'non_affecte')
            ->assertJsonPath('data.zone_id', null)
            ->assertJsonPath('data.zone_notice', 'Votre signalement est enregistré. Il n\'est pas encore rattaché à une zone. L\'équipe habilitée pourra l\'affecter.');

        $reportId = $created->json('data.id');
        $zone = $this->zone('ZONE-TEST-NORD');
        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->getJson('/api/v1/reports/'.$reportId)->assertNotFound();
        $this->getJson('/api/v1/operator/reports?zone_assignment=non_affecte')->assertNotFound();

        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/operator/reports?zone_assignment=non_affecte')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reportId);

        $this->postJson('/api/v1/operator/reports/'.$reportId.'/assign-zone', [
            'zone_id' => $zone->id,
        ])->assertOk()
            ->assertJsonPath('data.zone_assignment', 'affecte');

        $this->assertDatabaseHas('report_events', [
            'user_report_id' => $reportId,
            'event_type' => 'zone_assigned',
        ]);
    }

    public function test_open_duplicate_on_same_session_returns_conflict(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $sessionId = $this->completeSession($user);
        $payload = [
            'category' => 'latence',
            'description' => 'Latence ressentie pendant le test.',
            'test_session_id' => $sessionId,
        ];

        $this->postJson('/api/v1/reports', $payload)->assertCreated();
        $this->postJson('/api/v1/reports', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'conflict');
    }

    public function test_other_subscriber_cannot_read_report_attachment_or_feedback(): void
    {
        $owner = $this->subscriber();
        $other = $this->subscriber();
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Signalement du titulaire uniquement.',
            'test_session_id' => $sessionId,
        ])->json('data.id');

        $attachmentId = $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('photo.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/tests/'.$sessionId.'/feedback', [
            'rating' => 'utile',
        ])->assertCreated();

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/reports/'.$reportId)->assertNotFound();
        $this->getJson('/api/v1/reports/'.$reportId.'/attachments/'.$attachmentId)->assertNotFound();
        $this->getJson('/api/v1/tests/'.$sessionId.'/feedback')->assertNotFound();
        $this->postJson('/api/v1/tests/'.$sessionId.'/feedback', ['rating' => 'utile'])->assertNotFound();
    }

    public function test_zone_operator_cannot_read_another_zone_report_or_test(): void
    {
        $north = $this->zone('ZONE-TEST-NORD');
        $south = $this->zone('ZONE-TEST-SUD');
        $owner = $this->subscriber($south);
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'debit_faible',
            'description' => 'Debit faible declare en zone sud.',
            'test_session_id' => $sessionId,
        ])->json('data.id');
        $attachmentId = $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->pngUpload('capture.png'),
        ], ['Accept' => 'application/json'])->json('data.id');

        $supportNorth = $this->operator('support_agent', $north);
        Sanctum::actingAs($supportNorth);
        $this->getJson('/api/v1/reports/'.$reportId)->assertNotFound();
        $this->getJson('/api/v1/reports/'.$reportId.'/attachments/'.$attachmentId)->assertNotFound();
        $this->getJson('/api/v1/operator/tests?zone_id='.$south->id)->assertNotFound();
        $this->patchJson('/api/v1/operator/reports/'.$reportId, [
            'status' => 'en_cours_analyse',
        ])->assertNotFound();
    }

    public function test_global_role_can_read_all_zones(): void
    {
        $south = $this->zone('ZONE-TEST-SUD');
        $owner = $this->subscriber($south);
        Sanctum::actingAs($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement visible par le role global.',
        ])->json('data.id');

        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/reports/'.$reportId)->assertOk();
        $this->getJson('/api/v1/operator/tests')->assertOk();
    }

    public function test_forbidden_transition_returns_422_and_analyst_cannot_qualify(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Signalement a qualifier ensuite.',
        ])->json('data.id');

        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->patchJson('/api/v1/operator/reports/'.$reportId, [
            'status' => 'resolu',
        ])->assertStatus(422);

        $analyst = $this->operator('analyst', $zone);
        Sanctum::actingAs($analyst);
        $this->getJson('/api/v1/reports/'.$reportId)->assertOk();
        $this->patchJson('/api/v1/operator/reports/'.$reportId, [
            'status' => 'en_cours_analyse',
        ])->assertForbidden();
    }

    public function test_internal_comment_is_hidden_from_subscriber(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement avec commentaire interne.',
        ])->json('data.id');

        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->postJson('/api/v1/reports/'.$reportId.'/comments', [
            'body' => 'Note interne support',
            'is_internal' => true,
        ])->assertCreated();

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/reports/'.$reportId)
            ->assertOk()
            ->assertJsonMissing(['body' => 'Note interne support']);
    }

    public function test_attachment_security_rejects_fake_pdf_oversize_and_fourth_file(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement avec pieces jointes.',
        ])->json('data.id');

        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('preuve.pdf', 'ceci nest pas un pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', "%PDF-1.4\nfake"),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $tooBig = UploadedFile::fake()->create('gros.pdf', 5121, 'application/pdf');
        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $tooBig,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        foreach (['a.jpg', 'b.jpg', 'c.jpg'] as $name) {
            $this->post('/api/v1/reports/'.$reportId.'/attachments', [
                'file' => $this->jpegUpload($name),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('d.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_create_rate_limit_returns_429(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/reports', [
                'category' => 'autre',
                'description' => 'Signalement manuel numero '.$i.' pour le quota.',
            ])->assertCreated();
        }

        $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement manuel au-dela du quota horaire.',
        ])->assertStatus(429);
    }

    public function test_feedback_is_unique_and_does_not_change_diagnosis(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $sessionId = $this->completeSession($user);

        $this->postJson('/api/v1/tests/'.$sessionId.'/feedback', [
            'rating' => 'partiel',
            'comment' => 'Le conseil Wi-Fi etait clair.',
        ])->assertCreated();

        $this->postJson('/api/v1/tests/'.$sessionId.'/feedback', [
            'rating' => 'utile',
        ])->assertStatus(409);

        $this->getJson('/api/v1/tests/'.$sessionId.'/diagnosis')->assertOk();
        $this->assertDatabaseCount('diagnosis_feedback', 1);
    }

    public function test_reopen_once_within_seven_days_then_refuse_second_or_late_reopen(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Signalement a resoudre puis rouvrir.',
        ])->json('data.id');

        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->patchJson('/api/v1/operator/reports/'.$reportId, ['status' => 'en_cours_analyse'])->assertOk();
        $this->patchJson('/api/v1/operator/reports/'.$reportId, ['status' => 'resolu'])->assertOk();

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/reports/'.$reportId.'/reopen')->assertOk()
            ->assertJsonPath('data.status', 'en_cours_analyse');

        Sanctum::actingAs($support);
        $this->patchJson('/api/v1/operator/reports/'.$reportId, ['status' => 'resolu'])->assertOk();

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/reports/'.$reportId.'/reopen')->assertStatus(422);

        $late = UserReport::query()->findOrFail($reportId);
        $late->forceFill([
            'status' => 'resolu',
            'reopen_count' => 0,
            'resolved_at' => now()->subDays(8),
        ])->save();
        $this->postJson('/api/v1/reports/'.$reportId.'/reopen')->assertStatus(422);
    }

    public function test_reopen_conflicts_when_another_open_report_exists_for_the_session(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);
        $first = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Premier signalement de la session.',
            'test_session_id' => $sessionId,
        ])->json('data.id');

        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->patchJson('/api/v1/operator/reports/'.$first, ['status' => 'en_cours_analyse'])->assertOk();
        $this->patchJson('/api/v1/operator/reports/'.$first, ['status' => 'resolu'])->assertOk();

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Second signalement ouvert sur la meme session.',
            'test_session_id' => $sessionId,
        ])->assertCreated();

        $this->postJson('/api/v1/reports/'.$first.'/reopen')->assertStatus(409);
    }

    public function test_report_events_reject_direct_sql_update(): void
    {
        $event = $this->createEvent();

        try {
            DB::transaction(function () use ($event): void {
                DB::update('UPDATE report_events SET event_type = ? WHERE id = ?', ['changed', $event->id]);
            });
            $this->fail('UPDATE SQL aurait du etre rejete');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }
    }

    public function test_report_events_reject_direct_sql_delete(): void
    {
        $event = $this->createEvent();

        try {
            DB::transaction(function () use ($event): void {
                DB::delete('DELETE FROM report_events WHERE id = ?', [$event->id]);
            });
            $this->fail('DELETE SQL aurait du etre rejete');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }
    }

    public function test_failed_event_insert_rolls_back_transition(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Signalement pour tester le rollback.',
        ])->json('data.id');

        ReportEventWriter::$failNextInsert = true;
        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $this->patchJson('/api/v1/operator/reports/'.$reportId, [
            'status' => 'en_cours_analyse',
        ])->assertStatus(500);

        $this->assertDatabaseHas('user_reports', [
            'id' => $reportId,
            'status' => 'en_attente_de_qualification',
        ]);
    }

    public function test_operator_test_list_hides_name_and_email(): void
    {
        $zone = $this->zone('ZONE-TEST-NORD');
        $owner = $this->subscriber($zone);
        Sanctum::actingAs($owner);
        $this->completeSession($owner);

        $support = $this->operator('support_agent', $zone);
        Sanctum::actingAs($support);
        $response = $this->getJson('/api/v1/operator/tests')->assertOk();
        $encoded = json_encode($response->json('data'));
        $this->assertStringNotContainsString($owner->email, (string) $encoded);
        $this->assertStringNotContainsString($owner->name, (string) $encoded);
        $this->assertSame('non disponible', $response->json('data.0.packet_loss_label'));
    }

    public function test_owner_can_download_attachment_after_access_check(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement avec telechargement.',
        ])->json('data.id');
        $attachmentId = $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('photo.jpg'),
        ], ['Accept' => 'application/json'])->json('data.id');

        $this->get('/api/v1/reports/'.$reportId.'/attachments/'.$attachmentId)
            ->assertOk();
    }

    public function test_failed_storage_put_does_not_create_attachment_record(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement pour echec de stockage.',
        ])->json('data.id');

        ReportService::$failNextPut = true;
        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('photo.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(500)
            ->assertJsonPath('error.code', 'internal_error');

        $this->assertSame(0, ReportAttachment::query()->where('user_report_id', $reportId)->count());
        $this->assertSame([], Storage::disk('local')->allFiles('reports/'.$reportId));
    }

    public function test_sql_failure_after_file_write_deletes_the_physical_file(): void
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement pour echec SQL apres ecriture.',
        ])->json('data.id');

        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('premier.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        ReportEventWriter::$failNextInsert = true;
        $this->post('/api/v1/reports/'.$reportId.'/attachments', [
            'file' => $this->jpegUpload('second.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(500);

        $this->assertSame(1, ReportAttachment::query()->where('user_report_id', $reportId)->count());
        $this->assertCount(1, Storage::disk('local')->allFiles('reports/'.$reportId));
    }

    private function subscriber(?GeographicZone $zone = null, bool $withZone = true): User
    {
        $user = User::factory()->withRole('subscriber')->create();
        $zone ??= $withZone ? $this->zone('ZONE-TEST-NORD') : null;
        $user->profile()->update(['geographic_zone_id' => $zone?->id]);
        UserConsent::query()->updateOrCreate(
            ['user_id' => $user->id, 'consent_type' => 'terms'],
            ['granted' => true, 'granted_at' => now(), 'source' => 'test'],
        );
        UserConsent::query()->updateOrCreate(
            ['user_id' => $user->id, 'consent_type' => 'measurements'],
            ['granted' => true, 'granted_at' => now(), 'source' => 'test'],
        );

        return $user->fresh(['roles.permissions', 'profile', 'consents']);
    }

    private function operator(string $role, GeographicZone $zone): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);

        return $user->fresh(['roles.permissions', 'profile']);
    }

    private function zone(string $code): GeographicZone
    {
        return GeographicZone::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $code, 'is_simulated' => true],
        );
    }

    private function createEvent(): ReportEvent
    {
        $user = $this->subscriber();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement pour tester append-only.',
        ])->assertCreated();

        return ReportEvent::query()->firstOrFail();
    }

    private function completeSession(User $user, bool $wifiDegraded = false): string
    {
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = [
            'started_at' => now()->subSeconds(12)->utc()->toIso8601String(),
            'finished_at' => now()->utc()->toIso8601String(),
            'server_id' => $created->json('data.server.id'),
            'measurement_token' => $created->json('data.measurement_token'),
            'network' => [
                'download_mbps' => $wifiDegraded ? 2.8 : 12.5,
                'upload_mbps' => $wifiDegraded ? 1.5 : 4.2,
                'rtt_ms' => $wifiDegraded ? 40 : 18.4,
                'http_response_time_variation_ms' => 2.1,
                'http_response_time_variation_available' => true,
                'packet_loss_pct' => null,
                'packet_loss_available' => false,
                'packet_loss_unavailable_reason' => 'http_tcp_cannot_establish_packet_loss',
                'server_response_quality' => 'ok',
                'measurement_server_status' => 'ok',
                'measurement_server_status_source' => 'go_measurement_server',
            ],
            'wifi' => $wifiDegraded ? [
                'available' => true,
                'collection_status' => 'collected',
                'connection_state' => 'connected',
                'connection_state_status' => 'available',
                'connection_state_source' => 'android_connectivity_manager',
                'rssi_dbm' => -82,
                'rssi_status' => 'available',
                'rssi_source' => 'android_wifi_manager',
                'link_speed_mbps' => 12,
                'link_speed_status' => 'available',
                'link_speed_source' => 'android_wifi_manager',
                'ssid_collected' => false,
                'bssid_collected' => false,
            ] : [
                'available' => false,
                'collection_status' => 'not_collected',
                'ssid_collected' => false,
                'bssid_collected' => false,
            ],
            'conditions' => [
                'connection_type' => 'unknown',
                'app_version' => '0.5.0',
            ],
        ];
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)->assertOk();

        return $created->json('data.id');
    }

    private function jpegUpload(string $name): UploadedFile
    {
        $bytes = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==');

        return UploadedFile::fake()->createWithContent($name, $bytes ?: '');
    }

    private function pngUpload(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z/C/HgAFfwKBAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent($name, $bytes ?: '');
    }
}
