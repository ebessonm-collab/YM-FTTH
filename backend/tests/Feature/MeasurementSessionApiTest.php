<?php

namespace Tests\Feature;

use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use App\Services\MeasurementTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeasurementSessionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
    }

    public function test_anonymous_cannot_create_or_list_tests(): void
    {
        $this->postJson('/api/v1/tests')->assertUnauthorized();
        $this->getJson('/api/v1/tests')->assertUnauthorized();
    }

    public function test_subscriber_creates_session_and_receives_temporary_token(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/tests');

        $response->assertCreated()
            ->assertJsonPath('data.status', 'created')
            ->assertJsonPath('data.server.base_url', 'http://127.0.0.1:8085')
            ->assertJsonPath('data.instructions.download_path', '/download')
            ->assertJsonPath('data.is_simulated', false);

        $token = $response->json('data.measurement_token');
        $this->assertIsString($token);
        $this->assertStringStartsWith('mct1.', $token);

        $session = TestSession::query()->findOrFail($response->json('data.id'));
        $this->assertSame(hash('sha256', $token), $session->measurement_token_hash);
        $this->assertNotNull($session->expires_at);
    }

    public function test_results_are_recorded_and_history_is_isolated(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        $other = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $sessionId = $created->json('data.id');
        $token = $created->json('data.measurement_token');
        $serverId = $created->json('data.server.id');

        $payload = $this->resultPayload($serverId, $token);

        $this->postJson("/api/v1/tests/{$sessionId}/results", $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.measurement.download_mbps', 12.5)
            ->assertJsonPath('data.measurement.packet_loss_available', false)
            ->assertJsonPath('data.measurement.packet_loss_pct', null)
            ->assertJsonPath('data.measurement.packet_loss_label', 'non disponible')
            ->assertJsonPath('data.measurement.is_simulated', false)
            ->assertJsonPath('data.diagnosis', null);

        $this->getJson('/api/v1/tests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $sessionId)
            ->assertJsonPath('meta.total', 1);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/tests/{$sessionId}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/tests')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_expired_or_invalid_token_cannot_submit_results(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $sessionId = $created->json('data.id');
        $serverId = $created->json('data.server.id');

        $this->postJson("/api/v1/tests/{$sessionId}/results", $this->resultPayload($serverId, 'mct1.aaa.bbb'))
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $session = TestSession::query()->findOrFail($sessionId);
        $session->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->postJson("/api/v1/tests/{$sessionId}/results", $this->resultPayload($serverId, $created->json('data.measurement_token')))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'measurement_session_expired');
    }

    public function test_invented_packet_loss_is_rejected_when_unavailable(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();

        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['network']['packet_loss_available'] = false;
        $payload['network']['packet_loss_pct'] = 0.4;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_second_identical_submit_is_idempotent(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)->assertOk();
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame(1, TestSession::query()->find($created->json('data.id'))->networkMeasurement()->count());
    }

    public function test_operator_cannot_create_subscriber_test_session(): void
    {
        $support = User::factory()->withRole('support_agent')->create();
        Sanctum::actingAs($support);

        $this->postJson('/api/v1/tests')->assertForbidden();
    }

    public function test_admin_can_list_test_servers(): void
    {
        $admin = User::factory()->withRole('administrator')->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/test-servers')
            ->assertOk()
            ->assertJsonPath('data.0.base_url', 'http://127.0.0.1:8085');
    }

    public function test_token_service_detects_expired_claim(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $token = $created->json('data.measurement_token');

        $this->travel(20)->minutes();

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $this->resultPayload(
            $created->json('data.server.id'),
            $token,
        ))->assertStatus(409);

        $this->assertNotNull(app(MeasurementTokenService::class));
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
                'jitter_ms' => 2.1,
                'jitter_available' => true,
                'packet_loss_pct' => null,
                'packet_loss_available' => false,
                'packet_loss_unavailable_reason' => 'http_tcp_cannot_establish_packet_loss',
                'server_response_quality' => 'ok',
            ],
            'wifi' => [
                'available' => false,
                'rssi_dbm' => null,
                'band_ghz' => null,
                'ssid_collected' => false,
            ],
            'conditions' => [
                'connection_type' => 'unknown',
                'app_version' => '0.3.0',
            ],
        ];
    }
}
