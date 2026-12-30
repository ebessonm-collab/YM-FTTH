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
        $response->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_csrf_cookie_endpoint_is_available_for_the_spa(): void
    {
        $this->withHeaders([
            'Origin' => 'http://127.0.0.1:5173',
            'Referer' => 'http://127.0.0.1:5173/login',
        ])->get('/sanctum/csrf-cookie')
            ->assertNoContent();
    }
}
