<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class IncidentConcurrencyTest extends TestCase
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
    }

    public function test_two_concurrent_transformations_create_a_single_incident(): void
    {
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-INC-CONC',
            'name' => 'Zone concurrence incident fictive',
            'is_simulated' => true,
        ]);
        $supervisor = User::factory()->withRole('supervisor')->create();
        $supervisor->profile()->update(['geographic_zone_id' => $zone->id]);
        $alert = Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'acces_collectif',
            'status' => 'confirmee',
            'episode_state' => 'active',
            'observation_state' => 'nouvelle',
            'is_simulated' => true,
        ]);

        $script = base_path('tests/Support/concurrent_incident_transform.php');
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

        $first = new Process([PHP_BINARY, $script, (string) $supervisor->id, $alert->id], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, (string) $supervisor->id, $alert->id], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $this->assertTrue($first->isSuccessful(), $first->getErrorOutput().$first->getOutput());
        $this->assertTrue($second->isSuccessful(), $second->getErrorOutput().$second->getOutput());
        $this->assertSame(1, Incident::query()->count());
        $codes = [$first->getOutput(), $second->getOutput()];
        $this->assertContains('201', $codes);
        $this->assertContains('409', $codes);
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }
}
