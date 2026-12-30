<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_allows_the_local_dashboard_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://127.0.0.1:5173',
        ])->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:5173');
    }
}
