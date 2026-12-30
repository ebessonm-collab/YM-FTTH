<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AlertEvent;
use App\Models\AuditLog;
use App\Models\CorrelationSetting;
use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CorrelationSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertCorrelationTest extends TestCase
{
    use RefreshDatabase;

    private TestServer $server;

    private GeographicZone $zone;

    private GeographicZone $otherZone;

    private CarbonImmutable $evaluatedAt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seed(CorrelationSettingsSeeder::class);
        $this->server = TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
        $this->zone = GeographicZone::query()->create([
            'code' => 'ZONE-ALERT-C-NORD',
            'name' => 'Zone alerte Nord fictive',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
        $this->otherZone = GeographicZone::query()->create([
            'code' => 'ZONE-ALERT-C-SUD',
            'name' => 'Zone alerte Sud fictive',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
        $this->evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');
    }

    public function test_new_anomaly_opens_one_candidate_episode(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();

        $this->assertSame(1, Alert::query()->count());
        $alert = Alert::query()->firstOrFail();
        $this->assertSame('a_qualifier', $alert->status);
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('nouvelle', $alert->observation_state);
        $this->assertSame(1, $alert->observations()->count());
        $this->assertNotSame('confirmee', $alert->status);
        $this->assertNoIncident();
        $this->assertTrue(AlertEvent::query()->where('event_type', 'episode_opened')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'alert.episode_opened')->exists());
    }

    public function test_persistence_updates_the_same_episode(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $firstId = Alert::query()->value('id');

        $this->evaluate($this->evaluatedAt->addMinutes(5));

        $this->assertSame(1, Alert::query()->count());
        $alert = Alert::query()->firstOrFail();
        $this->assertSame($firstId, $alert->id);
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertSame(2, $alert->observations()->count());
        $this->assertSame('a_qualifier', $alert->status);
    }

    public function test_interrupted_anomaly_keeps_episode_nouvelle_until_next_consecutive_positive(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();
        $this->assertSame('nouvelle', $alert->observation_state);

        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->assertSame('active', $alert->fresh()->episode_state);
        $this->assertSame('nouvelle', $alert->fresh()->observation_state);

        $resumeAt = $this->evaluatedAt->addMinutes(21);
        $this->seedMeasuredSubscribers(10, 4, finishedAt: $resumeAt->subMinutes(3));
        $this->evaluate($resumeAt);

        $alert->refresh();
        $this->assertSame(1, Alert::query()->count());
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('nouvelle', $alert->observation_state);
        $this->assertSame('a_qualifier', $alert->status);

        $this->evaluate($resumeAt->addMinutes(5));
        $alert->refresh();
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertSame('a_qualifier', $alert->status);
    }

    public function test_two_consecutive_misses_end_the_episode_as_disparue(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();

        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->assertSame('active', $alert->fresh()->episode_state);

        $this->evaluate($this->evaluatedAt->addMinutes(21));
        $alert->refresh();
        $this->assertSame('ended', $alert->episode_state);
        $this->assertSame('disparue', $alert->observation_state);
        $this->assertSame('a_qualifier', $alert->status);
    }

    public function test_new_anomaly_after_disappearance_opens_a_distinct_episode(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $firstId = Alert::query()->value('id');
        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->evaluate($this->evaluatedAt->addMinutes(21));

        $later = $this->evaluatedAt->addMinutes(30);
        $this->seedMeasuredSubscribers(10, 4, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $this->assertSame(2, Alert::query()->count());
        $this->assertNotSame($firstId, Alert::query()->where('episode_state', 'active')->value('id'));
        $this->assertSame('nouvelle', Alert::query()->where('episode_state', 'active')->value('observation_state'));
    }

    public function test_manual_correlation_command_runs_when_scheduler_is_disabled(): void
    {
        config(['correlation.scheduler_enabled' => false]);
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();

        $this->assertSame(1, Alert::query()->count());
        $this->assertSame('a_qualifier', Alert::query()->value('status'));
        $this->assertSame(0, Incident::query()->count());
    }

    public function test_disappearance_closes_episode_then_new_anomaly_opens_a_distinct_episode(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $firstId = Alert::query()->value('id');

        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->evaluate($this->evaluatedAt->addMinutes(21));

        $closed = Alert::query()->findOrFail($firstId);
        $this->assertSame('ended', $closed->episode_state);
        $this->assertSame('disparue', $closed->observation_state);
        $this->assertNotNull($closed->ended_at);

        $later = $this->evaluatedAt->addMinutes(30);
        $this->seedMeasuredSubscribers(10, 4, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $this->assertSame(2, Alert::query()->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());
        $this->assertNotSame($firstId, Alert::query()->where('episode_state', 'active')->value('id'));
    }

    public function test_replaying_the_same_evaluation_creates_no_duplicate(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();
        $this->evaluate();

        $this->assertSame(1, Alert::query()->count());
        $this->assertSame(1, Alert::query()->firstOrFail()->observations()->count());
    }

    public function test_threshold_not_met_creates_no_alert(): void
    {
        $this->seedMeasuredSubscribers(10, 3);
        $this->evaluate();

        $this->assertSame(0, Alert::query()->count());
    }

    public function test_degraded_unknown_wifi_and_untrusted_zone_create_no_alert(): void
    {
        $this->seedMeasuredSubscribers(10, 0);
        $this->completedSession($this->subscriber(), 'anomalie_probable_serveur_mesure', serverStatus: 'degraded', diagnosticStatus: 'inconclusive');
        $this->completedSession($this->subscriber(), 'resultat_insuffisant', serverStatus: 'unknown', diagnosticStatus: 'inconclusive');
        for ($i = 0; $i < 4; $i++) {
            $this->completedSession($this->subscriber(), 'degradation_probable_wifi');
        }
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', zoneSource: 'client');

        $this->evaluate();

        $this->assertSame(0, Alert::query()->count());
    }

    public function test_simulated_alert_keeps_simulation_label(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();

        $alert = Alert::query()->firstOrFail();
        $this->assertTrue($alert->is_simulated);
        $this->assertSame('Simulation — données fictives', $alert->simulation_label);
    }

    public function test_custom_settings_are_applied_to_episode_creation(): void
    {
        CorrelationSetting::query()->whereKey('min_distinct_subscribers')->update(['value' => '5']);
        CorrelationSetting::query()->whereKey('min_abnormal_ratio')->update(['value' => '0.50']);
        $this->seedMeasuredSubscribers(5, 3);
        $this->evaluate();

        $this->assertSame(1, Alert::query()->count());
        $this->assertSame('a_qualifier', Alert::query()->value('status'));
    }

    public function test_support_and_supervisor_can_qualify_in_their_zone(): void
    {
        $alert = $this->openCandidate();
        $support = $this->operator('support_agent', $this->zone->id);
        Sanctum::actingAs($support);

        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm', [
            'comment' => 'Qualification support de zone.',
        ])->assertOk()->assertJsonPath('data.status', 'confirmee');

        $this->assertNoIncident();
        $this->assertTrue(AuditLog::query()->where('action', 'alert.confirmed')->exists());
    }

    public function test_supervisor_can_reject_with_reason(): void
    {
        $alert = $this->openCandidate();
        Sanctum::actingAs($this->operator('supervisor', $this->zone->id));

        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/reject', [
            'reason' => 'Concentration non confirmée après vérification.',
        ])->assertOk()->assertJsonPath('data.status', 'rejetee');
    }

    public function test_analyst_can_read_but_cannot_qualify(): void
    {
        $alert = $this->openCandidate();
        Sanctum::actingAs($this->operator('analyst', $this->zone->id));

        $this->getJson('/api/v1/operator/alerts/'.$alert->id)->assertOk();
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm')->assertForbidden();
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/reject', [
            'reason' => 'Tentative analyste.',
        ])->assertForbidden();
        $this->assertSame('a_qualifier', $alert->fresh()->status);
    }

    public function test_zone_isolation_returns_404_for_another_zone(): void
    {
        $alert = $this->openCandidate();
        Sanctum::actingAs($this->operator('support_agent', $this->otherZone->id));

        $this->getJson('/api/v1/operator/alerts/'.$alert->id)->assertNotFound();
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm')->assertNotFound();
    }

    public function test_administrator_can_qualify_globally(): void
    {
        $alert = $this->openCandidate();
        Sanctum::actingAs($this->operator('administrator', $this->otherZone->id));

        $this->getJson('/api/v1/operator/alerts')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm')->assertOk()
            ->assertJsonPath('data.status', 'confirmee');
        $this->assertNoIncident();
    }

    public function test_reject_without_reason_is_422_and_double_qualification_is_409(): void
    {
        $alert = $this->openCandidate();
        Sanctum::actingAs($this->operator('support_agent', $this->zone->id));

        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/reject', [])->assertStatus(422);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm')->assertOk();
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/confirm')->assertStatus(409);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/reject', [
            'reason' => 'Trop tard.',
        ])->assertStatus(409);
    }

    public function test_alert_payload_exposes_aggregates_only(): void
    {
        $user = $this->subscriber();
        $this->seedMeasuredSubscribers(9, 3);
        $this->completedSession($user, 'degradation_probable_connexion');
        $this->evaluate();

        Sanctum::actingAs($this->operator('analyst', $this->zone->id));
        $response = $this->getJson('/api/v1/operator/alerts/'.Alert::query()->value('id'))->assertOk();
        $encoded = $response->getContent();

        $this->assertStringNotContainsString($user->email, $encoded);
        $this->assertStringNotContainsString($user->name, $encoded);
        $this->assertStringNotContainsString((string) $user->id, $encoded);
        $response->assertJsonPath('data.zone_limit', 'zone_declaree_profil');
        $response->assertJsonMissingPath('data.user_id');
        $this->assertArrayNotHasKey('description', $response->json('data'));
    }

    public function test_alert_events_are_append_only(): void
    {
        $this->openCandidate();
        $event = AlertEvent::query()->firstOrFail();

        $this->expectException(\RuntimeException::class);
        $event->forceFill(['event_type' => 'altered'])->save();
    }

    private function openCandidate(): Alert
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->evaluate();

        return Alert::query()->firstOrFail();
    }

    private function evaluate(?CarbonImmutable $at = null): void
    {
        Artisan::call('correlation:evaluate', [
            '--zone' => $this->zone->id,
            '--evaluated-at' => ($at ?? $this->evaluatedAt)->toIso8601String(),
            '--force' => true,
        ]);
    }

    private function operator(string $role, string $zoneId): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->profile()->update(['geographic_zone_id' => $zoneId]);

        return $user->fresh(['roles.permissions', 'profile']);
    }

    private function seedMeasuredSubscribers(int $total, int $abnormal, bool $simulated = false, ?CarbonImmutable $finishedAt = null): void
    {
        for ($i = 0; $i < $total; $i++) {
            $code = $i < $abnormal ? 'degradation_probable_connexion' : 'connexion_satisfaisante';
            $this->completedSession($this->subscriber(), $code, simulated: $simulated, finishedAt: $finishedAt);
        }
    }

    private function subscriber(): User
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);

        return $user->fresh(['profile']);
    }

    private function completedSession(
        User $user,
        string $conclusion,
        string $serverStatus = 'ok',
        string $diagnosticStatus = 'conclusive',
        ?string $zoneSource = 'profile',
        bool $simulated = false,
        ?CarbonImmutable $finishedAt = null,
    ): void {
        $finished = $finishedAt ?? $this->evaluatedAt->subMinutes(4);
        $session = TestSession::query()->create([
            'user_id' => $user->id,
            'test_server_id' => $this->server->id,
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => $zoneSource,
            'status' => 'completed',
            'started_at' => $finished->subSeconds(12),
            'finished_at' => $finished,
            'is_simulated' => $simulated,
        ]);

        NetworkMeasurement::query()->create([
            'test_session_id' => $session->id,
            'download_mbps' => 12.5,
            'upload_mbps' => 4.2,
            'rtt_ms' => 18.4,
            'http_response_time_variation_available' => true,
            'packet_loss_available' => false,
            'measurement_server_status' => $serverStatus,
            'measurement_server_status_source' => $serverStatus === 'unknown' ? null : 'go_measurement_server',
            'source' => 'prototype_measurement',
            'is_simulated' => $simulated,
        ]);

        DiagnosisRun::query()->create([
            'test_session_id' => $session->id,
            'conclusion_code' => $conclusion,
            'diagnostic_status' => $diagnosticStatus,
            'conclusion_label' => $conclusion,
            'confidence' => 0.5,
            'engine_version' => '4.0.0',
            'ruleset_version' => '2026-12-30-r3',
            'measurement_server_status' => $serverStatus,
            'disclaimer' => 'Hypothèse de prototype.',
        ]);
    }

    private function assertNoIncident(): void
    {
        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_reports')->count());
    }
}
