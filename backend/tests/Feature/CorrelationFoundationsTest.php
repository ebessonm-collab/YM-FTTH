<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AlertComment;
use App\Models\AlertEvidence;
use App\Models\AlertObservation;
use App\Models\CorrelationSetting;
use App\Models\GeographicZone;
use App\Models\User;
use App\Models\UserConsent;
use App\Modules\Correlation\CorrelationSettings;
use App\Modules\Correlation\CorrelationSettingsValidator;
use App\Support\PermissionCatalog;
use Database\Seeders\CorrelationSettingsSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CorrelationFoundationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seed(CorrelationSettingsSeeder::class);
    }

    public function test_alert_models_and_relations_can_be_persisted_without_subscriber_identity(): void
    {
        $zone = $this->zone('ZONE-ALERT-NORD');
        $assignee = User::factory()->withRole('supervisor')->create();

        $alert = Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'mesures_et_signalements',
            'config_version' => '2026-12-30-c1',
            'status' => 'ouverte',
            'episode_state' => 'active',
            'observation_state' => 'nouvelle',
            'priority' => 'normale',
            'confidence' => 0.40,
            'distinct_subscribers' => 10,
            'source' => 'correlation',
            'is_simulated' => true,
            'simulation_label' => Alert::SIMULATION_NOTICE,
            'assigned_to' => $assignee->id,
            'window_started_at' => now()->subMinutes(15),
            'last_observed_at' => now(),
        ]);

        AlertEvidence::query()->create([
            'alert_id' => $alert->id,
            'evidence_type' => 'agregat_zone',
            'payload' => [
                'distinct_subscribers' => 10,
                'abnormal_ratio' => 0.40,
            ],
        ]);
        AlertObservation::query()->create([
            'alert_id' => $alert->id,
            'observed_at' => now(),
            'distinct_subscribers' => 10,
            'sample_size' => 25,
            'abnormal_ratio' => 0.40,
            'payload' => ['window_minutes' => 15],
        ]);
        AlertComment::query()->create([
            'alert_id' => $alert->id,
            'user_id' => $assignee->id,
            'body' => 'Commentaire interne de structure, sans identité d\'abonné.',
        ]);

        $alert->refresh()->load(['zone', 'evidence', 'observations', 'comments', 'assignee']);

        $this->assertTrue($alert->zone->is($zone));
        $this->assertCount(1, $alert->evidence);
        $this->assertCount(1, $alert->observations);
        $this->assertCount(1, $alert->comments);
        $this->assertTrue($alert->assignee->is($assignee));
        $this->assertTrue($alert->is_simulated);
        $this->assertSame('Simulation — données fictives', $alert->simulation_label);
        $this->assertArrayNotHasKey('user_id', $alert->evidence->first()->payload);
        $this->assertArrayNotHasKey('email', $alert->observations->first()->payload ?? []);
        $this->assertTrue($zone->alerts()->whereKey($alert->id)->exists());
    }

    public function test_migration_keeps_existing_alert_tables_and_adds_foundations(): void
    {
        foreach (['alerts', 'alert_evidence', 'alert_comments', 'incident_alerts', 'model_versions', 'geographic_zones', 'audit_logs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        $this->assertTrue(Schema::hasTable('correlation_settings'));
        $this->assertTrue(Schema::hasTable('alert_observations'));
        $this->assertTrue(Schema::hasColumn('alerts', 'episode_state'));
        $this->assertTrue(Schema::hasColumn('alerts', 'rule_code'));
        $this->assertFalse(Schema::hasTable('alerts_new'));

        $indexes = collect(DB::select("SELECT indexname FROM pg_indexes WHERE tablename IN ('alerts', 'test_sessions', 'user_reports')"))
            ->pluck('indexname');
        $this->assertTrue($indexes->contains('alerts_one_active_episode_per_zone_rule_nature'));
        $this->assertTrue($indexes->contains('test_sessions_zone_finished_at_index'));
        $this->assertTrue($indexes->contains('user_reports_geographic_zone_id_status_created_at_index'));
    }

    public function test_correlation_settings_defaults_and_validation(): void
    {
        $defaults = CorrelationSettings::defaults();
        $this->assertSame('10', $defaults['min_distinct_subscribers']);
        $this->assertSame('0.40', $defaults['min_abnormal_ratio']);
        $this->assertSame('15', $defaults['observation_window_minutes']);
        $this->assertSame('5', $defaults['evaluation_interval_minutes']);
        $this->assertSame('10', CorrelationSetting::query()->find('min_distinct_subscribers')?->value);
        $this->assertFalse(Schema::hasColumn('diagnosis_settings', 'min_distinct_subscribers'));

        $validator = new CorrelationSettingsValidator;
        $ok = $validator->validate(['min_distinct_subscribers' => 12], CorrelationSettings::current());
        $this->assertTrue($ok['ok']);

        $invalid = $validator->validate([
            'min_abnormal_ratio' => 1.5,
            'evaluation_interval_minutes' => 30,
            'observation_window_minutes' => 15,
        ], CorrelationSettings::current());
        $this->assertFalse($invalid['ok']);
        $this->assertArrayHasKey('min_abnormal_ratio', $invalid['errors']);
        $this->assertArrayHasKey('evaluation_interval_minutes', $invalid['errors']);
    }

    public function test_correlation_seeder_does_not_overwrite_custom_values_and_recreates_missing_keys(): void
    {
        $this->seed(CorrelationSettingsSeeder::class);
        CorrelationSetting::query()->whereKey('min_distinct_subscribers')->update(['value' => '12']);

        $this->seed(CorrelationSettingsSeeder::class);
        $this->assertSame('12', CorrelationSetting::query()->find('min_distinct_subscribers')?->value);

        CorrelationSetting::query()->whereKey('observation_window_minutes')->delete();
        $this->seed(CorrelationSettingsSeeder::class);

        $this->assertSame('12', CorrelationSetting::query()->find('min_distinct_subscribers')?->value);
        $this->assertSame('15', CorrelationSetting::query()->find('observation_window_minutes')?->value);
        $this->assertSame('0.40', CorrelationSetting::query()->find('min_abnormal_ratio')?->value);
    }

    public function test_database_seeder_preserves_custom_correlation_settings(): void
    {
        $this->seed(DatabaseSeeder::class);
        CorrelationSetting::query()->whereKey('min_distinct_subscribers')->update(['value' => '12']);
        CorrelationSetting::query()->whereKey('evaluation_interval_minutes')->delete();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('12', CorrelationSetting::query()->find('min_distinct_subscribers')?->value);
        $this->assertSame('5', CorrelationSetting::query()->find('evaluation_interval_minutes')?->value);
        $this->assertSame('15', CorrelationSetting::query()->find('observation_window_minutes')?->value);
    }

    public function test_alert_permissions_match_validated_roles(): void
    {
        $analyst = User::factory()->withRole('analyst')->create()->fresh(['roles.permissions']);
        $support = User::factory()->withRole('support_agent')->create()->fresh(['roles.permissions']);
        $supervisor = User::factory()->withRole('supervisor')->create()->fresh(['roles.permissions']);
        $admin = User::factory()->withRole('administrator')->create()->fresh(['roles.permissions']);

        $this->assertTrue($analyst->hasPermission(PermissionCatalog::ALERTS_READ));
        $this->assertTrue($analyst->hasPermission(PermissionCatalog::ALERTS_READ_ZONE));
        $this->assertFalse($analyst->hasPermission(PermissionCatalog::ALERTS_CONFIRM));
        $this->assertFalse($analyst->hasPermission(PermissionCatalog::ALERTS_REJECT));

        foreach ([$support, $supervisor] as $operator) {
            $this->assertTrue($operator->hasPermission(PermissionCatalog::ALERTS_READ_ZONE));
            $this->assertTrue($operator->hasPermission(PermissionCatalog::ALERTS_CONFIRM));
            $this->assertTrue($operator->hasPermission(PermissionCatalog::ALERTS_REJECT));
            $this->assertFalse($operator->hasPermission(PermissionCatalog::ALERTS_READ_ALL));
        }

        $this->assertTrue($admin->hasPermission(PermissionCatalog::ALERTS_READ_ALL));
        $this->assertTrue($admin->hasPermission(PermissionCatalog::ALERTS_CONFIRM));
        $this->assertTrue($admin->hasPermission(PermissionCatalog::ALERTS_REJECT));
    }

    public function test_alert_policy_isolates_zones_and_keeps_analyst_read_only(): void
    {
        $north = $this->zone('ZONE-ALERT-NORD');
        $south = $this->zone('ZONE-ALERT-SUD');
        $alert = Alert::query()->create([
            'geographic_zone_id' => $south->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'mesures_et_signalements',
            'status' => 'ouverte',
            'is_simulated' => true,
            'simulation_label' => Alert::SIMULATION_NOTICE,
        ]);

        $supportNorth = User::factory()->withRole('support_agent')->create();
        $supportNorth->profile()->update(['geographic_zone_id' => $north->id]);
        $supportNorth = $supportNorth->fresh(['roles.permissions', 'profile']);

        $analystSouth = User::factory()->withRole('analyst')->create();
        $analystSouth->profile()->update(['geographic_zone_id' => $south->id]);
        $analystSouth = $analystSouth->fresh(['roles.permissions', 'profile']);

        $admin = User::factory()->withRole('administrator')->create()->fresh(['roles.permissions', 'profile']);

        $this->assertFalse(Gate::forUser($supportNorth)->allows('view', $alert));
        $this->assertTrue(Gate::forUser($analystSouth)->allows('view', $alert));
        $this->assertFalse(Gate::forUser($analystSouth)->allows('qualify', $alert));
        $this->assertTrue(Gate::forUser($admin)->allows('view', $alert));
        $this->assertTrue(Gate::forUser($admin)->allows('qualify', $alert));
    }

    public function test_report_creation_still_does_not_create_an_alert(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $this->zone('ZONE-ALERT-NORD')->id]);
        UserConsent::query()->updateOrCreate(
            ['user_id' => $user->id, 'consent_type' => 'terms'],
            ['granted' => true, 'granted_at' => now(), 'source' => 'test'],
        );
        Sanctum::actingAs($user->fresh(['roles.permissions', 'profile', 'consents']));

        $this->postJson('/api/v1/reports', [
            'category' => 'wifi',
            'description' => 'Signalement de non regression Phase 5.',
        ])->assertCreated();

        $this->assertDatabaseCount('alerts', 0);
        $this->assertDatabaseCount('incident_reports', 0);
        $this->getJson('/api/v1/operator/alerts')->assertForbidden();
    }

    public function test_successive_episodes_are_allowed_but_two_active_episodes_are_rejected(): void
    {
        $zone = $this->zone('ZONE-ALERT-NORD');
        Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'mesures_et_signalements',
            'status' => 'ouverte',
            'episode_state' => 'ended',
            'ended_at' => now()->subHour(),
            'is_simulated' => true,
        ]);
        Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'mesures_et_signalements',
            'status' => 'ouverte',
            'episode_state' => 'active',
            'is_simulated' => true,
        ]);

        $this->expectException(QueryException::class);
        Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'mesures_et_signalements',
            'status' => 'ouverte',
            'episode_state' => 'active',
            'is_simulated' => true,
        ]);
    }

    private function zone(string $code): GeographicZone
    {
        return GeographicZone::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $code, 'is_simulated' => true],
        );
    }
}
