<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\CorrelationSetting;
use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\NetworkMeasurement;
use App\Models\ReportEvent;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use App\Models\UserReport;
use App\Modules\Correlation\CorrelationEngine;
use Carbon\CarbonImmutable;
use Database\Seeders\CorrelationSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CorrelationEngineTest extends TestCase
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
            'code' => 'ZONE-CORR-NORD',
            'name' => 'Zone corrélation Nord fictive',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
        $this->evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');
    }

    public function test_exactly_ten_subscribers_and_forty_percent_meets_thresholds(): void
    {
        $this->seedMeasuredSubscribers(10, 4);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(0.4, $result->abnormalRatio);
        $this->assertTrue($result->thresholdsMet);
        $this->assertTrue($result->candidate);
        $this->assertContains('seuils_atteints', $result->reasons);
        $this->assertNoSideEffects();
    }

    public function test_ten_subscribers_and_three_abnormal_does_not_meet_ratio(): void
    {
        $this->seedMeasuredSubscribers(10, 3);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(3, $result->distinctSubscribers);
        $this->assertFalse($result->minRatioMet);
        $this->assertFalse($result->thresholdsMet);
        $this->assertContains('seuil_ratio_non_atteint', $result->reasons);
    }

    public function test_nine_abnormal_subscribers_do_not_meet_minimum_sample(): void
    {
        $this->seedMeasuredSubscribers(9, 9);

        $result = $this->evaluate();

        $this->assertSame(9, $result->sampleSize);
        $this->assertSame(9, $result->distinctSubscribers);
        $this->assertSame(1.0, $result->abnormalRatio);
        $this->assertFalse($result->minSubscribersMet);
        $this->assertFalse($result->candidate);
        $this->assertContains('seuil_abonnes_non_atteint', $result->reasons);
    }

    public function test_twenty_subscribers_and_nine_abnormal_meets_thresholds(): void
    {
        $this->seedMeasuredSubscribers(20, 9);

        $result = $this->evaluate();

        $this->assertSame(20, $result->sampleSize);
        $this->assertSame(9, $result->distinctSubscribers);
        $this->assertSame(0.45, $result->abnormalRatio);
        $this->assertTrue($result->candidate);
    }

    public function test_one_subscriber_with_several_sessions_is_counted_once(): void
    {
        $user = $this->subscriber();
        $this->completedSession($user, 'degradation_probable_connexion');
        $this->completedSession($user, 'latence_anormale');
        $this->seedMeasuredSubscribers(9, 3);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(11, $result->technicalSignalCount);
        $this->assertTrue($result->thresholdsMet);
    }

    public function test_one_subscriber_with_several_reports_is_counted_once(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = $this->subscriber();
        $this->report($user, 'debit_faible');
        $this->report($user, 'latence');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(2, $result->reportSignalCount);
        $this->assertSame(1, $result->reportAbnormalSubscribers);
    }

    public function test_same_subscriber_with_measurement_and_report_counts_once(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = $this->subscriber();
        $this->completedSession($user, 'degradation_probable_connexion');
        $this->report($user, 'coupures_ressenties');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(4, $result->technicalAbnormalSubscribers);
        $this->assertSame(1, $result->reportAbnormalSubscribers);
        $this->assertSame('mesures_et_signalements', $result->sourceContribution);
        $this->assertArrayNotHasKey('user_id', $result->toArray());
        $this->assertArrayNotHasKey('email', $result->toArray());
    }

    public function test_wifi_only_anomaly_is_not_collective_access_anomaly(): void
    {
        $this->seedMeasuredSubscribers(6, 0);
        for ($i = 0; $i < 4; $i++) {
            $this->completedSession($this->subscriber(), 'degradation_probable_wifi');
        }
        $this->report($this->subscriber(), 'wifi');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(0, $result->distinctSubscribers);
        $this->assertSame(0, $result->reportSignalCount);
        $this->assertSame(1, $result->exclusions['signalement_wifi_exclu'] ?? 0);
        $this->assertFalse($result->candidate);
        $this->assertContains('seuil_ratio_non_atteint', $result->reasons);
    }

    public function test_unknown_measurement_server_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', serverStatus: 'unknown');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['serveur_unknown'] ?? 0);
    }

    public function test_unavailable_measurement_server_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'test_invalide_ou_serveur_indisponible', serverStatus: 'unavailable', diagnosticStatus: 'inconclusive');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['serveur_unavailable'] ?? 0);
    }

    public function test_degraded_measurement_server_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'anomalie_probable_serveur_mesure', serverStatus: 'degraded', diagnosticStatus: 'inconclusive');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['serveur_degraded'] ?? 0);
    }

    public function test_session_without_reliable_zone_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', zoneSource: 'client');
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', zoneSource: null);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(2, $result->exclusions['session_zone_non_fiable'] ?? 0);
    }

    public function test_report_without_reliable_zone_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $user = $this->subscriber();
        UserReport::query()->create([
            'user_id' => $user->id,
            'geographic_zone_id' => null,
            'zone_assignment' => 'non_affecte',
            'category' => 'debit_faible',
            'description' => 'Texte libre qui ne doit jamais servir de preuve.',
            'status' => 'en_attente_de_qualification',
            'is_simulated' => false,
        ]);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(0, $result->reportSignalCount);
    }

    public function test_rejected_report_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->report($this->subscriber(), 'debit_faible', status: 'rejete');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['signalement_rejete'] ?? 0);
    }

    public function test_data_outside_window_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession(
            $this->subscriber(),
            'degradation_probable_connexion',
            finishedAt: $this->evaluatedAt->subMinutes(15)->subSecond(),
        );
        $this->report(
            $this->subscriber(),
            'latence',
            submittedAt: $this->evaluatedAt->addSecond(),
        );

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
    }

    public function test_events_exactly_on_window_bounds_are_included(): void
    {
        $this->seedMeasuredSubscribers(8, 2);
        $this->completedSession(
            $this->subscriber(),
            'degradation_probable_connexion',
            finishedAt: $this->evaluatedAt->subMinutes(15),
        );
        $this->report(
            $this->subscriber(),
            'debit_faible',
            submittedAt: $this->evaluatedAt,
        );

        $result = $this->evaluate();

        $this->assertSame($this->evaluatedAt->subMinutes(15)->toIso8601String(), $result->windowStartedAt);
        $this->assertSame($this->evaluatedAt->toIso8601String(), $result->windowEndedAt);
        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertTrue($result->thresholdsMet);
    }

    public function test_simulated_data_keeps_simulation_label(): void
    {
        $this->seedMeasuredSubscribers(10, 4, simulated: true);

        $result = $this->evaluate();

        $this->assertTrue($result->isSimulated);
        $this->assertSame('Simulation — données fictives', $result->simulationLabel);
        $this->assertFalse($result->mixedData);
        $this->assertTrue($result->candidate);
    }

    public function test_mixed_simulated_and_real_data_are_evaluated_in_separate_perimeters(): void
    {
        $this->seedMeasuredSubscribers(8, 3, simulated: false);
        $this->seedMeasuredSubscribers(2, 1, simulated: true);

        $window = app(CorrelationEngine::class)->evaluateWindow($this->zone->id, $this->evaluatedAt);

        $this->assertSame(8, $window->real->sampleSize);
        $this->assertSame(2, $window->simulated->sampleSize);
        $this->assertFalse($window->real->candidate);
        $this->assertFalse($window->simulated->candidate);
        $this->assertTrue($window->real->insufficientAfterFilter);
        $this->assertTrue($window->simulated->insufficientAfterFilter);
        $this->assertContains('donnees_mixtes_non_melangees', $window->real->reasons);
        $this->assertSame('6.1.0', CorrelationEngine::ENGINE_VERSION);
    }

    public function test_custom_correlation_settings_are_used(): void
    {
        CorrelationSetting::query()->whereKey('min_distinct_subscribers')->update(['value' => '5']);
        CorrelationSetting::query()->whereKey('min_abnormal_ratio')->update(['value' => '0.50']);
        CorrelationSetting::query()->whereKey('observation_window_minutes')->update(['value' => '10']);
        CorrelationSetting::query()->whereKey('config_version')->update(['value' => '2026-12-30-c2']);

        $this->seedMeasuredSubscribers(5, 3);
        $this->completedSession(
            $this->subscriber(),
            'degradation_probable_connexion',
            finishedAt: $this->evaluatedAt->subMinutes(12),
        );

        $result = $this->evaluate();

        $this->assertSame('2026-12-30-c2', $result->configVersion);
        $this->assertSame(10, $result->observationWindowMinutes);
        $this->assertSame(5, $result->minDistinctSubscribers);
        $this->assertSame(0.5, $result->minAbnormalRatio);
        $this->assertSame(5, $result->sampleSize);
        $this->assertSame(3, $result->distinctSubscribers);
        $this->assertTrue($result->candidate);
    }

    public function test_empty_zone_returns_explainable_result_without_error(): void
    {
        $result = $this->evaluate();

        $this->assertSame(0, $result->sampleSize);
        $this->assertSame(0, $result->distinctSubscribers);
        $this->assertNull($result->abnormalRatio);
        $this->assertFalse($result->candidate);
        $this->assertContains('absence_de_donnees', $result->reasons);
        $this->assertContains('seuil_abonnes_non_atteint', $result->reasons);
        $this->assertNoSideEffects();
    }

    public function test_inconclusive_diagnosis_is_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'resultat_insuffisant', diagnosticStatus: 'inconclusive');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['diagnostic_inconclusif'] ?? 0);
    }

    public function test_identical_inputs_produce_identical_results(): void
    {
        $this->seedMeasuredSubscribers(10, 4);

        $first = $this->evaluate()->toArray();
        $second = $this->evaluate()->toArray();

        $this->assertSame($first, $second);
    }

    public function test_profile_zone_is_copied_server_side_and_marked_profile(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'profile',
        ]);
    }

    public function test_client_zone_is_marked_client_even_when_it_matches_profile(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests', ['zone_id' => $this->zone->id])->assertCreated();
        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'client',
        ]);
    }

    public function test_missing_zone_is_marked_none(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => null,
            'zone_source' => 'none',
        ]);
    }

    public function test_profile_zone_is_unchanged_after_store_results(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $this->postJson(
            '/api/v1/tests/'.$created->json('data.id').'/results',
            $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token')),
        )->assertOk();

        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'profile',
            'status' => 'completed',
        ]);
    }

    public function test_store_results_cannot_replace_initial_zone(): void
    {
        $otherZone = GeographicZone::query()->create([
            'code' => 'ZONE-CORR-SUD',
            'name' => 'Zone corrélation Sud fictive',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['zone_id'] = $otherZone->id;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)->assertOk();

        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'profile',
        ]);
        $this->assertDatabaseMissing('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $otherZone->id,
        ]);
    }

    public function test_client_zone_never_becomes_profile_when_results_are_stored(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone->id]);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests', ['zone_id' => $this->zone->id])->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['zone_id'] = $this->zone->id;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)->assertOk();

        $this->assertDatabaseHas('test_sessions', [
            'id' => $created->json('data.id'),
            'geographic_zone_id' => $this->zone->id,
            'zone_source' => 'client',
        ]);
    }

    public function test_historical_sessions_without_zone_source_stay_excluded(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->completedSession($this->subscriber(), 'degradation_probable_connexion', zoneSource: null);

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['session_zone_non_fiable'] ?? 0);
        $this->assertDatabaseHas('test_sessions', [
            'zone_source' => null,
            'geographic_zone_id' => $this->zone->id,
        ]);
    }

    public function test_wifi_report_alone_does_not_contribute_to_sample_size(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->report($this->subscriber(), 'wifi');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(0, $result->reportSignalCount);
        $this->assertSame(1, $result->exclusions['signalement_wifi_exclu'] ?? 0);
    }

    public function test_other_report_alone_does_not_contribute_to_sample_size(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $this->report($this->subscriber(), 'autre');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(0, $result->reportSignalCount);
        $this->assertSame(1, $result->exclusions['signalement_autre_exclu'] ?? 0);
    }

    public function test_wifi_report_with_admissible_measurement_counts_via_measurement(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = $this->subscriber();
        $this->completedSession($user, 'degradation_probable_connexion');
        $this->report($user, 'wifi');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(4, $result->technicalAbnormalSubscribers);
        $this->assertSame(0, $result->reportAbnormalSubscribers);
        $this->assertSame(1, $result->exclusions['signalement_wifi_exclu'] ?? 0);
        $this->assertSame('mesures', $result->sourceContribution);
    }

    public function test_other_report_plus_admissible_report_counts_once(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = $this->subscriber();
        $this->report($user, 'autre');
        $this->report($user, 'debit_faible');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(1, $result->reportSignalCount);
        $this->assertSame(1, $result->reportAbnormalSubscribers);
        $this->assertSame(1, $result->exclusions['signalement_autre_exclu'] ?? 0);
    }

    public function test_several_admissible_reports_from_same_subscriber_do_not_duplicate(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = $this->subscriber();
        $this->report($user, 'debit_faible');
        $this->report($user, 'latence');
        $this->report($user, 'coupures_ressenties');

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame(3, $result->reportSignalCount);
        $this->assertSame(1, $result->reportAbnormalSubscribers);
    }

    public function test_admissible_report_categories_still_count(): void
    {
        $this->report($this->subscriber(), 'debit_faible');
        $this->report($this->subscriber(), 'latence');
        $this->report($this->subscriber(), 'coupures_ressenties');

        $result = $this->evaluate();

        $this->assertSame(3, $result->sampleSize);
        $this->assertSame(3, $result->distinctSubscribers);
        $this->assertSame(3, $result->reportSignalCount);
        $this->assertSame('signalements', $result->sourceContribution);
    }

    public function test_excluded_report_categories_are_listed_in_exclusion_reasons(): void
    {
        $this->report($this->subscriber(), 'wifi');
        $this->report($this->subscriber(), 'autre');

        $result = $this->evaluate();

        $this->assertSame(0, $result->sampleSize);
        $this->assertSame(1, $result->exclusions['signalement_wifi_exclu'] ?? 0);
        $this->assertSame(1, $result->exclusions['signalement_autre_exclu'] ?? 0);
        $this->assertContains('absence_de_donnees', $result->reasons);
    }

    public function test_free_text_never_changes_report_admissibility(): void
    {
        $wifi = $this->report($this->subscriber(), 'wifi');
        $wifi->forceFill(['description' => 'debit faible coupure latence panne fibre'])->save();
        $other = $this->report($this->subscriber(), 'autre');
        $other->forceFill(['description' => 'debit_faible latence coupures_ressenties'])->save();
        $qualifiedWifi = $this->report($this->subscriber(), 'debit_faible');
        $qualifiedWifi->forceFill([
            'qualified_category' => 'wifi',
            'description' => 'debit faible confirme par le texte',
        ])->save();
        $qualifiedAccess = $this->report($this->subscriber(), 'autre');
        $qualifiedAccess->forceFill([
            'qualified_category' => 'latence',
            'description' => 'texte sans mot technique',
        ])->save();

        $result = $this->evaluate();

        $this->assertSame(1, $result->sampleSize);
        $this->assertSame(1, $result->distinctSubscribers);
        $this->assertSame(1, $result->reportSignalCount);
        $this->assertSame(2, $result->exclusions['signalement_wifi_exclu'] ?? 0);
        $this->assertSame(1, $result->exclusions['signalement_autre_exclu'] ?? 0);
        $encoded = json_encode($result->toArray());
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('debit faible coupure', $encoded);
        $this->assertStringNotContainsString('panne fibre', $encoded);
    }

    public function test_operator_assigned_report_is_reliable_without_using_free_text(): void
    {
        $this->seedMeasuredSubscribers(9, 3);
        $user = User::factory()->withRole('subscriber')->create();
        $report = UserReport::query()->create([
            'user_id' => $user->id,
            'geographic_zone_id' => $this->zone->id,
            'zone_assignment' => 'affecte',
            'category' => 'debit_faible',
            'description' => 'IGNORE THIS TEXT debit_faible panne fibre',
            'status' => 'en_attente_de_qualification',
            'is_simulated' => false,
        ]);
        ReportEvent::query()->create([
            'user_report_id' => $report->id,
            'actor_user_id' => User::factory()->withRole('admin')->create()->id,
            'event_type' => 'zone_assigned',
            'payload' => ['zone_id' => $this->zone->id],
        ]);
        $report->forceFill(['created_at' => $this->evaluatedAt->subMinutes(3)])->save();

        $result = $this->evaluate();

        $this->assertSame(10, $result->sampleSize);
        $this->assertSame(4, $result->distinctSubscribers);
        $this->assertSame('mesures_et_signalements', $result->sourceContribution);
        $this->assertSame(1, $result->reportAbnormalSubscribers);
        $encoded = json_encode($result->toArray());
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('IGNORE THIS TEXT', $encoded);
        $this->assertStringNotContainsString($user->email, $encoded);
    }

    public function test_engine_does_not_create_alerts_incidents_or_change_reports(): void
    {
        $this->seedMeasuredSubscribers(10, 4);
        $report = $this->report($this->subscriber(), 'autre');
        $status = $report->status;

        $this->evaluate();

        $this->assertSame(0, Alert::query()->count());
        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_reports')->count());
        $this->assertSame($status, $report->fresh()->status);
        $this->assertDatabaseCount('alert_observations', 0);
    }

    private function evaluate()
    {
        return app(CorrelationEngine::class)->evaluate($this->zone->id, $this->evaluatedAt);
    }

    private function seedMeasuredSubscribers(int $total, int $abnormal, bool $simulated = false): void
    {
        for ($i = 0; $i < $total; $i++) {
            $code = $i < $abnormal ? 'degradation_probable_connexion' : 'connexion_satisfaisante';
            $this->completedSession($this->subscriber(), $code, simulated: $simulated);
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
    ): TestSession {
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

        return $session;
    }

    private function report(
        User $user,
        string $category,
        string $status = 'en_attente_de_qualification',
        bool $simulated = false,
        ?CarbonImmutable $submittedAt = null,
    ): UserReport {
        $report = UserReport::query()->create([
            'user_id' => $user->id,
            'geographic_zone_id' => $this->zone->id,
            'zone_assignment' => 'affecte',
            'category' => $category,
            'description' => 'Observation déclarée par un abonné de test.',
            'status' => $status,
            'is_simulated' => $simulated,
        ]);
        $report->forceFill(['created_at' => $submittedAt ?? $this->evaluatedAt->subMinutes(2)])->save();

        return $report->fresh();
    }

    private function assertNoSideEffects(): void
    {
        $this->assertSame(0, Alert::query()->count());
        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_reports')->count());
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
                'app_version' => '0.3.1',
            ],
        ];
    }
}
