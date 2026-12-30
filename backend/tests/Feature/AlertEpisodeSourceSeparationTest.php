<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AlertEvent;
use App\Models\AlertObservation;
use App\Models\AuditLog;
use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use App\Modules\Correlation\AlertEpisodeService;
use Carbon\CarbonImmutable;
use Database\Seeders\CorrelationSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertEpisodeSourceSeparationTest extends TestCase
{
    use RefreshDatabase;

    private TestServer $server;

    private GeographicZone $zone;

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
            'code' => 'ZONE-ALERT-SOURCE',
            'name' => 'Zone séparation source fictive',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
        $this->evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');
    }

    public function test_simulated_to_real_closes_old_episode_and_opens_a_new_candidate(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $old = Alert::query()->firstOrFail();
        $this->assertTrue($old->is_simulated);
        $this->assertSame('a_qualifier', $old->status);

        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(10, 4, simulated: false, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $old->refresh();
        $this->assertSame('ended', $old->episode_state);
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $old->observation_state);
        $this->assertTrue($old->is_simulated);
        $this->assertSame('Simulation — données fictives', $old->simulation_label);
        $this->assertSame('a_qualifier', $old->status);
        $this->assertNotNull($old->ended_at);
        $this->assertSame(1, $old->observations()->count());

        $active = Alert::query()->where('episode_state', 'active')->firstOrFail();
        $this->assertNotSame($old->id, $active->id);
        $this->assertFalse($active->is_simulated);
        $this->assertNull($active->simulation_label);
        $this->assertSame('a_qualifier', $active->status);
        $this->assertSame('nouvelle', $active->observation_state);
        $this->assertSame(2, Alert::query()->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());

        $event = AlertEvent::query()
            ->where('alert_id', $old->id)
            ->where('event_type', 'episode_ended')
            ->firstOrFail();
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $event->payload['reason'] ?? null);
        $this->assertTrue(AuditLog::query()->where('action', 'alert.episode_ended')->exists());
        $this->assertHomogeneousObservations();
        $this->assertNoIncident();
    }

    public function test_real_to_simulated_closes_old_episode_and_opens_a_new_candidate(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $old = Alert::query()->firstOrFail();
        $this->assertFalse($old->is_simulated);

        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(10, 4, simulated: true, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $old->refresh();
        $this->assertSame('ended', $old->episode_state);
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $old->observation_state);
        $this->assertFalse($old->is_simulated);
        $this->assertNull($old->simulation_label);
        $this->assertSame('a_qualifier', $old->status);

        $active = Alert::query()->where('episode_state', 'active')->firstOrFail();
        $this->assertTrue($active->is_simulated);
        $this->assertSame('Simulation — données fictives', $active->simulation_label);
        $this->assertSame('a_qualifier', $active->status);
        $this->assertHomogeneousObservations();
        $this->assertNoIncident();
    }

    public function test_confirmed_or_rejected_episode_never_changes_nature(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $confirmed = Alert::query()->firstOrFail();
        Sanctum::actingAs($this->operator('support_agent'));
        $this->postJson('/api/v1/operator/alerts/'.$confirmed->id.'/confirm', [
            'comment' => 'Qualification avant changement de nature.',
        ])->assertOk();

        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(10, 4, simulated: false, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $confirmed->refresh();
        $this->assertSame('confirmee', $confirmed->status);
        $this->assertTrue($confirmed->is_simulated);
        $this->assertSame('ended', $confirmed->episode_state);
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $confirmed->observation_state);

        $active = Alert::query()->where('episode_state', 'active')->firstOrFail();
        $this->assertSame('a_qualifier', $active->status);
        $this->assertFalse($active->is_simulated);

        Sanctum::actingAs($this->operator('supervisor'));
        $this->postJson('/api/v1/operator/alerts/'.$active->id.'/reject', [
            'reason' => 'Rejet avant un second changement de nature.',
        ])->assertOk();

        $again = $later->addMinutes(16);
        $this->seedMeasuredSubscribers(10, 4, simulated: true, finishedAt: $again->subMinutes(3));
        $this->evaluate($again);

        $active->refresh();
        $this->assertSame('rejetee', $active->status);
        $this->assertFalse($active->is_simulated);
        $this->assertSame('ended', $active->episode_state);

        $newest = Alert::query()->where('episode_state', 'active')->firstOrFail();
        $this->assertSame('a_qualifier', $newest->status);
        $this->assertTrue($newest->is_simulated);
        $this->assertSame(3, Alert::query()->count());
        $this->assertNoIncident();
    }

    public function test_refresh_never_overwrites_episode_nature(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $this->evaluate($this->evaluatedAt->addMinutes(5));

        $alert = Alert::query()->firstOrFail();
        $this->assertSame(1, Alert::query()->count());
        $this->assertTrue($alert->is_simulated);
        $this->assertSame('Simulation — données fictives', $alert->simulation_label);
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertHomogeneousObservations();
    }

    public function test_replaying_a_source_change_evaluation_creates_no_duplicate_or_extra_close(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(10, 4, simulated: false, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);
        $this->evaluate($later);

        $this->assertSame(2, Alert::query()->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());
        $this->assertSame(1, AlertEvent::query()->where('event_type', 'episode_ended')->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->firstOrFail()->observations()->count());
        $this->assertNoIncident();
    }

    public function test_simulated_episode_still_disappears_after_two_empty_misses(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();

        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->assertSame('active', $alert->fresh()->episode_state);
        $this->assertTrue($alert->fresh()->is_simulated);

        $this->evaluate($this->evaluatedAt->addMinutes(21));
        $alert->refresh();
        $this->assertSame('ended', $alert->episode_state);
        $this->assertSame('disparue', $alert->observation_state);
        $this->assertTrue($alert->is_simulated);
        $this->assertSame(1, Alert::query()->count());
    }

    public function test_consecutive_persistence_and_disappearance_remain_unchanged_for_real_data(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $this->evaluate($this->evaluatedAt->addMinutes(5));
        $alert = Alert::query()->firstOrFail();
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertFalse($alert->is_simulated);

        $this->evaluate($this->evaluatedAt->addMinutes(21));
        $this->assertSame('active', $alert->fresh()->episode_state);

        $this->evaluate($this->evaluatedAt->addMinutes(26));
        $alert->refresh();
        $this->assertSame('ended', $alert->episode_state);
        $this->assertSame('disparue', $alert->observation_state);
        $this->assertFalse($alert->is_simulated);
        $this->assertNoIncident();
    }

    public function test_real_episode_ignores_an_arriving_simulated_session(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();

        $later = $this->evaluatedAt->addMinute();
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', simulated: true, finishedAt: $later);
        $this->evaluate($later);

        $alert->refresh();
        $this->assertSame('active', $alert->episode_state);
        $this->assertFalse($alert->is_simulated);
        $this->assertNull($alert->simulation_label);
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertSame(1, Alert::query()->count());
        $this->assertSame(2, $alert->observations()->count());
        $this->assertFalse(AlertEvent::query()->where('payload->reason', AlertEpisodeService::SOURCE_CHANGED)->exists());
    }

    public function test_simulated_episode_ignores_an_arriving_real_session(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();

        $later = $this->evaluatedAt->addMinute();
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', simulated: false, finishedAt: $later);
        $this->evaluate($later);

        $alert->refresh();
        $this->assertSame('active', $alert->episode_state);
        $this->assertTrue($alert->is_simulated);
        $this->assertSame('Simulation — données fictives', $alert->simulation_label);
        $this->assertSame(1, Alert::query()->count());
        $this->assertSame(2, $alert->observations()->count());
    }

    public function test_mixed_window_with_enough_real_data_keeps_the_real_candidate(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->seedMeasuredSubscribers(2, 1, simulated: true);
        $this->evaluate();

        $alert = Alert::query()->where('is_simulated', false)->firstOrFail();
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('a_qualifier', $alert->status);
        $this->assertSame(0, Alert::query()->where('is_simulated', true)->count());
        $this->assertSame(10, $alert->observations()->firstOrFail()->sample_size);
    }

    public function test_mixed_window_with_enough_simulated_data_keeps_the_simulated_candidate(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);
        $this->seedMeasuredSubscribers(2, 1, simulated: false);
        $this->evaluate();

        $alert = Alert::query()->where('is_simulated', true)->firstOrFail();
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('Simulation — données fictives', $alert->simulation_label);
        $this->assertSame(0, Alert::query()->where('is_simulated', false)->count());
        $this->assertSame(10, $alert->observations()->firstOrFail()->sample_size);
    }

    public function test_window_insufficient_after_filter_does_not_miss_or_reset_persistence(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $this->evaluate($this->evaluatedAt->addMinutes(5));
        $alert = Alert::query()->firstOrFail();
        $this->assertSame('persistante', $alert->observation_state);

        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(3, 1, simulated: false, finishedAt: $later->subMinutes(3));
        $this->seedMeasuredSubscribers(2, 1, simulated: true, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $alert->refresh();
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('persistante', $alert->observation_state);
        $this->assertFalse($alert->is_simulated);
        $this->assertSame(2, $alert->observations()->count());
        $this->assertNull($alert->ended_at);
    }

    public function test_nature_change_under_threshold_closes_without_opening_a_new_episode(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $old = Alert::query()->firstOrFail();
        $observations = $old->observations()->count();

        $later = $this->evaluatedAt->addMinutes(16);
        $this->seedMeasuredSubscribers(3, 2, simulated: true, finishedAt: $later->subMinutes(3));
        $this->evaluate($later);

        $old->refresh();
        $this->assertSame('ended', $old->episode_state);
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $old->observation_state);
        $this->assertFalse($old->is_simulated);
        $this->assertSame($observations, $old->observations()->count());
        $this->assertSame(1, Alert::query()->count());
        $this->assertSame(0, Alert::query()->where('episode_state', 'active')->count());
        $event = AlertEvent::query()->where('alert_id', $old->id)->where('event_type', 'episode_ended')->firstOrFail();
        $this->assertSame(AlertEpisodeService::SOURCE_CHANGED, $event->payload['reason'] ?? null);
    }

    public function test_first_same_nature_negative_evaluation_keeps_the_episode_active(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $alert = Alert::query()->firstOrFail();

        $this->evaluate($this->evaluatedAt->addMinutes(16));

        $alert->refresh();
        $this->assertSame('active', $alert->episode_state);
        $this->assertSame('nouvelle', $alert->observation_state);
        $this->assertSame(2, $alert->observations()->count());
        $miss = AlertObservation::query()
            ->where('alert_id', $alert->id)
            ->where('observed_at', $this->evaluatedAt->addMinutes(16))
            ->firstOrFail();
        $this->assertFalse((bool) $miss->payload['candidate']);
    }

    public function test_second_consecutive_same_nature_negative_evaluation_ends_as_disparue(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->evaluate();
        $this->evaluate($this->evaluatedAt->addMinutes(16));
        $this->evaluate($this->evaluatedAt->addMinutes(21));

        $alert = Alert::query()->firstOrFail();
        $this->assertSame('ended', $alert->episode_state);
        $this->assertSame('disparue', $alert->observation_state);
        $this->assertFalse($alert->is_simulated);
    }

    public function test_replaying_a_mixed_evaluation_is_idempotent(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: false);
        $this->seedMeasuredSubscribers(2, 1, simulated: true);
        $this->evaluate();
        $this->evaluate();

        $this->assertSame(1, Alert::query()->count());
        $this->assertSame(1, Alert::query()->firstOrFail()->observations()->count());
        $this->assertFalse(Alert::query()->firstOrFail()->is_simulated);
    }

    public function test_scheduler_stays_disabled_by_default(): void
    {
        $this->assertFalse((bool) config('correlation.scheduler_enabled'));
        $this->assertNotSame('true', env('CORRELATION_SCHEDULER_ENABLED'));
        $this->assertNoIncident();
    }

    private function evaluate(?CarbonImmutable $at = null): void
    {
        Artisan::call('correlation:evaluate', [
            '--zone' => $this->zone->id,
            '--evaluated-at' => ($at ?? $this->evaluatedAt)->toIso8601String(),
            '--force' => true,
        ]);
    }

    private function operator(string $role): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);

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
        bool $simulated = false,
        ?CarbonImmutable $finishedAt = null,
    ): void {
        $finished = $finishedAt ?? $this->evaluatedAt->subMinutes(4);
        $session = TestSession::query()->create([
            'user_id' => $user->id,
            'test_server_id' => $this->server->id,
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'profile',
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
            'measurement_server_status' => 'ok',
            'measurement_server_status_source' => 'go_measurement_server',
            'source' => 'prototype_measurement',
            'is_simulated' => $simulated,
        ]);

        DiagnosisRun::query()->create([
            'test_session_id' => $session->id,
            'conclusion_code' => $conclusion,
            'diagnostic_status' => 'conclusive',
            'conclusion_label' => $conclusion,
            'confidence' => 0.5,
            'engine_version' => '4.0.0',
            'ruleset_version' => '2026-12-30-r3',
            'measurement_server_status' => 'ok',
            'disclaimer' => 'Hypothèse de prototype.',
        ]);
    }

    private function assertHomogeneousObservations(): void
    {
        foreach (Alert::query()->get() as $alert) {
            $natures = AlertObservation::query()
                ->where('alert_id', $alert->id)
                ->get()
                ->map(fn (AlertObservation $observation) => (bool) ($observation->payload['is_simulated'] ?? false))
                ->unique()
                ->values();

            $this->assertCount(1, $natures);
            $this->assertSame((bool) $alert->is_simulated, $natures->first());
        }
    }

    private function assertNoIncident(): void
    {
        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_reports')->count());
    }
}
