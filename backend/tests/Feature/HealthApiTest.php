<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_is_public_and_reports_database_and_postgis(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.service', 'moov-connect-ai-api')
            ->assertJsonPath('data.database', 'ok')
            ->assertJsonPath('data.postgis', 'ok')
            ->assertJsonPath('data.version', '0.1.0')
            ->assertJsonPath('meta.demo_mode', true)
            ->assertHeader('X-Request-Id');

        $this->assertNotEmpty($response->json('meta.request_id'));
        $this->assertArrayNotHasKey('password', $response->json('data'));
        $this->assertArrayNotHasKey('env', $response->json('data'));
    }

    public function test_health_echoes_a_valid_request_id(): void
    {
        $response = $this->getJson('/api/v1/health', [
            'X-Request-Id' => 'phase1-health-check-01',
        ]);

        $response->assertOk()
            ->assertHeader('X-Request-Id', 'phase1-health-check-01')
            ->assertJsonPath('meta.request_id', 'phase1-health-check-01');
    }

    public function test_health_is_rate_limited(): void
    {
        config(['moov.health_rate_limit_per_minute' => 2]);

        $this->getJson('/api/v1/health')->assertOk();
        $this->getJson('/api/v1/health')->assertOk();

        $this->getJson('/api/v1/health')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited')
            ->assertJsonPath('error.message', 'Trop de requêtes. Réessayez plus tard.');
    }
}
