<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MetaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_requires_sanctum_authentication(): void
    {
        $this->get('/api/v1/meta')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertJsonPath('error.message', 'Authentification requise.')
            ->assertHeader('X-Request-Id');
    }

    public function test_meta_returns_socle_information_when_authenticated(): void
    {
        $user = User::factory()->create([
            'name' => 'Compte Test Phase 1',
            'email' => 'phase1.test@example.test',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('data.api_version', 'v1')
            ->assertJsonPath('data.app_version', '0.1.0')
            ->assertJsonPath('data.phase', 1)
            ->assertJsonPath('data.auth', 'sanctum')
            ->assertJsonPath('data.demo_mode', true)
            ->assertJsonPath('meta.demo_mode', true);
    }
}
