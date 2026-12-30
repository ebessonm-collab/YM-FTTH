<?php

namespace Tests\Feature;

use App\Models\DiagnosisFinding;
use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\Recommendation;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use App\Models\UserConsent;
use App\Modules\Diagnosis\DiagnosisRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DiagnosisApiTest extends TestCase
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
    }

    public function test_anonymous_cannot_read_diagnosis(): void
    {
        $this->getJson('/api/v1/tests/3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210/diagnosis')
            ->assertUnauthorized();
    }

    public function test_results_trigger_persisted_diagnosis_without_blocking_storage(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $this->grantMeasurementsConsent($user);
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = $this->wifiPayload(-82, 12);
        $payload['network']['download_mbps'] = 2.8;
        $payload['network']['upload_mbps'] = 1.5;
        $payload['network']['rtt_ms'] = 40;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.diagnosis.conclusion_code', 'degradation_probable_wifi')
            ->assertJsonPath('data.diagnosis.confidence', 0.57)
            ->assertJsonPath('data.diagnosis.engine_version', '4.0.0')
            ->assertJsonPath('data.diagnosis.ruleset_version', '2026-12-30-r3');

        $this->assertDatabaseHas('diagnosis_runs', [
            'test_session_id' => $created->json('data.id'),
            'conclusion_code' => 'degradation_probable_wifi',
            'engine_version' => '4.0.0',
            'ruleset_version' => '2026-12-30-r3',
        ]);
        $this->assertSame(1, DiagnosisFinding::query()->count());
        $this->assertSame(1, Recommendation::query()->count());
        $finding = DiagnosisFinding::query()->firstOrFail();
        $this->assertNotEmpty($finding->evidence);
        $this->assertSame('rssi_dbm', $finding->evidence[0]['indicator']);
    }

    public function test_owner_can_read_diagnosis_and_other_subscriber_gets_404(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        $other = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);

        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
            ->assertOk()
            ->assertJsonPath('data.test_session_id', $sessionId)
            ->assertJsonPath('data.packet_loss_available', false)
            ->assertJsonPath('data.packet_loss_label', 'non disponible')
            ->assertJsonPath('data.disclaimer', 'Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Hypothèses, pas une confirmation de panne. Ce n\'est pas une mesure officielle de Moov Africa. Une coupure physique de fibre ne peut pas être affirmée sans donnée opérateur.');

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_operator_roles_can_read_diagnosis_in_read_only(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);

        $zone = $this->zone('ZONE-TEST-NORD');
        $owner->profile()->update(['geographic_zone_id' => $zone->id]);
        TestSession::query()->where('id', $sessionId)->update(['geographic_zone_id' => $zone->id]);

        foreach (['support_agent', 'analyst', 'supervisor'] as $role) {
            $operator = User::factory()->withRole($role)->create();
            $operator->profile()->update(['geographic_zone_id' => $zone->id]);
            Sanctum::actingAs($operator);
            $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
                ->assertOk()
                ->assertJsonPath('data.test_session_id', $sessionId);
        }

        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
            ->assertOk()
            ->assertJsonPath('data.test_session_id', $sessionId);
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);

        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');
    }

    public function test_diagnosis_failure_does_not_prevent_measurement_storage(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();

        $this->mock(DiagnosisRunner::class, function ($mock): void {
            $mock->shouldReceive('runWithoutBlocking')->once()->andReturnNull();
        });

        $this->postJson(
            '/api/v1/tests/'.$created->json('data.id').'/results',
            $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token')),
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.measurement.download_mbps', 12.5);

        $this->assertDatabaseHas('network_measurements', [
            'test_session_id' => $created->json('data.id'),
        ]);
    }

    public function test_admin_can_read_and_update_diagnosis_settings(): void
    {
        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/diagnosis-settings')
            ->assertOk()
            ->assertJsonPath('data.thresholds.seuil_rssi_faible_dbm', -75)
            ->assertJsonPath('data.engine_version', '4.0.0');

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => ['seuil_latence_elevee_ms' => '90.00'],
        ])
            ->assertOk()
            ->assertJsonPath('data.thresholds.seuil_latence_elevee_ms', '90.00');

        $subscriber = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($subscriber);
        $this->getJson('/api/v1/admin/diagnosis-settings')->assertForbidden();
    }

    public function test_zone_operator_cannot_read_another_zone_diagnosis(): void
    {
        $north = $this->zone('ZONE-TEST-NORD');
        $south = $this->zone('ZONE-TEST-SUD');
        $owner = User::factory()->withRole('subscriber')->create();
        $owner->profile()->update(['geographic_zone_id' => $south->id]);
        Sanctum::actingAs($owner);
        $sessionId = $this->completeSession($owner);
        TestSession::query()->where('id', $sessionId)->update(['geographic_zone_id' => $south->id]);

        $analyst = User::factory()->withRole('analyst')->create();
        $analyst->profile()->update(['geographic_zone_id' => $north->id]);
        Sanctum::actingAs($analyst);
        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/tests/{$sessionId}/diagnosis")->assertOk();
    }

    public function test_missing_go_server_status_is_unknown_and_blocks_healthy_conclusion(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        unset($payload['network']['measurement_server_status'], $payload['network']['measurement_server_status_source']);

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.measurement.measurement_server_status', 'unknown')
            ->assertJsonPath('data.diagnosis.conclusion_code', 'resultat_insuffisant')
            ->assertJsonPath('data.diagnosis.measurement_server_status', 'unknown');
    }

    public function test_zero_transfer_alone_does_not_mark_server_unavailable(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['network']['download_mbps'] = 0;
        $payload['network']['upload_mbps'] = 0;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.measurement.measurement_server_status', 'ok')
            ->assertJsonPath('data.diagnosis.measurement_server_status', 'ok');

        $this->assertNotSame(
            'test_invalide_ou_serveur_indisponible',
            DiagnosisRun::query()->where('test_session_id', $created->json('data.id'))->value('conclusion_code'),
        );
    }

    public function test_settings_reject_invalid_and_incoherent_thresholds(): void
    {
        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => ['seuil_latence_elevee_ms' => 'abc'],
        ])->assertStatus(422);

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => ['seuil_latence_elevee_ms' => '-10'],
        ])->assertStatus(422);

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => ['seuil_latence_elevee_ms' => '9000'],
        ])->assertStatus(422);

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => [
                'seuil_rssi_faible_dbm' => -60,
                'seuil_rssi_confort_dbm' => -67,
            ],
        ])->assertStatus(422);

        $this->putJson('/api/v1/admin/diagnosis-settings', [
            'thresholds' => [
                'plancher_confiance' => '0.40',
                'plancher_confiance_utile' => '0.35',
            ],
        ])->assertStatus(422);
    }

    private function completeSession(User $user): string
    {
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $this->postJson(
            '/api/v1/tests/'.$created->json('data.id').'/results',
            $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token')),
        )->assertOk();

        $this->assertNotNull(DiagnosisRun::query()->where('test_session_id', $created->json('data.id'))->first());

        return $created->json('data.id');
    }

    private function zone(string $code): GeographicZone
    {
        return GeographicZone::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $code, 'is_simulated' => true],
        );
    }

    private function grantMeasurementsConsent(User $user): void
    {
        UserConsent::query()->updateOrCreate(
            ['user_id' => $user->id, 'consent_type' => 'measurements'],
            ['granted' => true, 'granted_at' => now(), 'source' => 'test'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resultPayload(string $serverId, string $token): array
    {
        return [
            'started_at' => now()->subSeconds(12)->utc()->toIso8601String(),
            'finished_at' => now()->utc()->toIso8601String(),
            'server_id' => $serverId,
            'measurement_token' => $token,
            'network' => [
                'download_mbps' => 12.5,
                'upload_mbps' => 4.2,
                'rtt_ms' => 18.4,
                'http_response_time_variation_ms' => 2.1,
                'http_response_time_variation_available' => true,
                'packet_loss_pct' => null,
                'packet_loss_available' => false,
                'packet_loss_unavailable_reason' => 'http_tcp_cannot_establish_packet_loss',
                'server_response_quality' => 'ok',
                'measurement_server_status' => 'ok',
                'measurement_server_status_source' => 'go_measurement_server',
            ],
            'wifi' => [
                'available' => false,
                'collection_status' => 'not_collected',
                'ssid_collected' => false,
                'bssid_collected' => false,
            ],
            'conditions' => [
                'connection_type' => 'unknown',
                'app_version' => '0.4.0',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wifiPayload(int $rssi, int $link): array
    {
        return [
            'available' => true,
            'collection_status' => 'collected',
            'connection_state' => 'connected',
            'connection_state_status' => 'available',
            'connection_state_source' => 'android_connectivity_manager',
            'rssi_dbm' => $rssi,
            'rssi_status' => 'available',
            'rssi_source' => 'android_wifi_manager',
            'link_speed_mbps' => $link,
            'link_speed_status' => 'available',
            'link_speed_source' => 'android_wifi_manager',
            'ssid_collected' => false,
            'bssid_collected' => false,
        ];
    }
}
