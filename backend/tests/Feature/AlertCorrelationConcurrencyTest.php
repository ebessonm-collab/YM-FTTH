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

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }
}
