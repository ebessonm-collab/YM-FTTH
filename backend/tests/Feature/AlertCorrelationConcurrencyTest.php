<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\DiagnosisRun;
use App\Models\GeographicZone;
use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CorrelationSettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AlertCorrelationConcurrencyTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
        $this->seedRoles();
        $this->seed(CorrelationSettingsSeeder::class);
    }

    public function test_two_concurrent_jobs_open_a_single_active_episode(): void
    {
        $server = TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-ALERT-CONC',
            'name' => 'Zone concurrence alerte fictive',
            'is_simulated' => true,
        ]);
        $evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');

        for ($i = 0; $i < 10; $i++) {
            $user = User::factory()->withRole('subscriber')->create();
            $user->profile()->update(['geographic_zone_id' => $zone->id]);
            $finished = $evaluatedAt->subMinutes(4);
            $session = TestSession::query()->create([
                'user_id' => $user->id,
                'test_server_id' => $server->id,
                'geographic_zone_id' => $zone->id,
                'zone_source' => 'profile',
                'status' => 'completed',
                'started_at' => $finished->subSeconds(12),
                'finished_at' => $finished,
                'is_simulated' => false,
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
                'is_simulated' => false,
            ]);
            DiagnosisRun::query()->create([
                'test_session_id' => $session->id,
                'conclusion_code' => $i < 4 ? 'degradation_probable_connexion' : 'connexion_satisfaisante',
                'diagnostic_status' => 'conclusive',
                'conclusion_label' => 'test',
                'confidence' => 0.5,
                'engine_version' => '4.0.0',
                'ruleset_version' => '2026-12-30-r3',
                'measurement_server_status' => 'ok',
                'disclaimer' => 'Hypothèse de prototype.',
            ]);
        }

        $script = base_path('tests/Support/concurrent_correlation_evaluate.php');
        $env = [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '5432',
            'DB_DATABASE' => 'moov_connect_test',
            'DB_USERNAME' => 'moov',
            'DB_PASSWORD' => 'change_me_local_only',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MEASUREMENT_TOKEN_SECRET' => 'phpunit-measurement-secret-local-only',
        ];

        $first = new Process([PHP_BINARY, $script, $zone->id, $evaluatedAt->toIso8601String()], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, $zone->id, $evaluatedAt->toIso8601String()], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $this->assertTrue($first->isSuccessful(), $first->getErrorOutput().$first->getOutput());
        $this->assertTrue($second->isSuccessful(), $second->getErrorOutput().$second->getOutput());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());
        $this->assertSame(1, Alert::query()->count());
    }

    public function test_two_concurrent_jobs_during_source_change_keep_a_single_active_episode(): void
    {
        $server = TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-ALERT-CONC-SOURCE',
            'name' => 'Zone concurrence changement de nature fictive',
            'is_simulated' => true,
        ]);
        $evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');
        $this->seedZoneSubscribers($server, $zone, $evaluatedAt, simulated: true);

        Artisan::call('correlation:evaluate', [
            '--zone' => $zone->id,
            '--evaluated-at' => $evaluatedAt->toIso8601String(),
            '--force' => true,
        ]);

        $old = Alert::query()->firstOrFail();
        $this->assertTrue($old->is_simulated);

        $later = $evaluatedAt->addMinutes(16);
        $this->seedZoneSubscribers($server, $zone, $later, simulated: false);

        $script = base_path('tests/Support/concurrent_correlation_evaluate.php');
        $env = $this->concurrencyEnv();
        $first = new Process([PHP_BINARY, $script, $zone->id, $later->toIso8601String()], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, $zone->id, $later->toIso8601String()], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $this->assertTrue($first->isSuccessful(), $first->getErrorOutput().$first->getOutput());
        $this->assertTrue($second->isSuccessful(), $second->getErrorOutput().$second->getOutput());
        $this->assertSame(2, Alert::query()->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());

        $old->refresh();
        $this->assertSame('ended', $old->episode_state);
        $this->assertSame('source_changed', $old->observation_state);
        $this->assertTrue($old->is_simulated);
        $this->assertSame('a_qualifier', $old->status);

        $active = Alert::query()->where('episode_state', 'active')->firstOrFail();
        $this->assertFalse($active->is_simulated);
        $this->assertSame('a_qualifier', $active->status);
        $this->assertSame(1, $active->observations()->count());
    }

    public function test_concurrent_real_and_simulated_evaluations_keep_isolated_episodes(): void
    {
        $server = TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-ALERT-CONC-NATURE',
            'name' => 'Zone concurrence natures fictive',
            'is_simulated' => true,
        ]);
        $evaluatedAt = CarbonImmutable::parse('2026-12-30T18:00:00Z');
        $this->seedZoneSubscribers($server, $zone, $evaluatedAt, simulated: false);
        $this->seedZoneSubscribers($server, $zone, $evaluatedAt, simulated: true);

        $script = base_path('tests/Support/concurrent_correlation_evaluate.php');
        $env = $this->concurrencyEnv();
        $first = new Process([PHP_BINARY, $script, $zone->id, $evaluatedAt->toIso8601String()], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, $zone->id, $evaluatedAt->toIso8601String()], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $this->assertTrue($first->isSuccessful(), $first->getErrorOutput().$first->getOutput());
        $this->assertTrue($second->isSuccessful(), $second->getErrorOutput().$second->getOutput());
        $this->assertSame(2, Alert::query()->where('episode_state', 'active')->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->where('is_simulated', false)->count());
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->where('is_simulated', true)->count());
        $this->assertSame('Simulation — données fictives', Alert::query()->where('is_simulated', true)->value('simulation_label'));
    }

    private function seedZoneSubscribers(TestServer $server, GeographicZone $zone, CarbonImmutable $evaluatedAt, bool $simulated): void
    {
        for ($i = 0; $i < 10; $i++) {
            $user = User::factory()->withRole('subscriber')->create();
            $user->profile()->update(['geographic_zone_id' => $zone->id]);
            $finished = $evaluatedAt->subMinutes(4);
            $session = TestSession::query()->create([
                'user_id' => $user->id,
                'test_server_id' => $server->id,
                'geographic_zone_id' => $zone->id,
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
                'conclusion_code' => $i < 4 ? 'degradation_probable_connexion' : 'connexion_satisfaisante',
                'diagnostic_status' => 'conclusive',
                'conclusion_label' => 'test',
                'confidence' => 0.5,
                'engine_version' => '4.0.0',
                'ruleset_version' => '2026-12-30-r3',
                'measurement_server_status' => 'ok',
                'disclaimer' => 'Hypothèse de prototype.',
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function concurrencyEnv(): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '5432',
            'DB_DATABASE' => 'moov_connect_test',
            'DB_USERNAME' => 'moov',
            'DB_PASSWORD' => 'change_me_local_only',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MEASUREMENT_TOKEN_SECRET' => 'phpunit-measurement-secret-local-only',
        ];
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }
}
