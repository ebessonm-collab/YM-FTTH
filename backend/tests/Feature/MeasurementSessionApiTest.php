<?php

namespace Tests\Feature;

use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\WifiMeasurement;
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
            ->assertJsonPath('data.measurement.http_response_time_variation_available', true)
            ->assertJsonPath('data.measurement.http_response_time_variation_label', 'variation du temps de réponse HTTP')
            ->assertJsonPath('data.measurement.packet_loss_available', false)
            ->assertJsonPath('data.measurement.packet_loss_pct', null)
            ->assertJsonPath('data.measurement.packet_loss_label', 'non disponible')
            ->assertJsonPath('data.measurement.is_simulated', false)
            ->assertJsonPath('data.diagnosis.conclusion_code', 'connexion_satisfaisante')
            ->assertJsonPath('data.diagnosis.packet_loss_label', 'non disponible')
            ->assertJsonMissingPath('data.measurement.jitter_ms');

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

    public function test_packet_loss_cannot_be_declared_available_without_udp_or_icmp(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();

        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['network']['packet_loss_available'] = true;
        $payload['network']['packet_loss_pct'] = 1.2;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_legacy_jitter_fields_are_accepted_and_stored_under_explicit_name(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        unset($payload['network']['http_response_time_variation_ms'], $payload['network']['http_response_time_variation_available']);
        $payload['network']['jitter_ms'] = 2.4;
        $payload['network']['jitter_available'] = true;

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.measurement.http_response_time_variation_ms', 2.4)
            ->assertJsonPath('data.measurement.http_response_time_variation_available', true);

        $stored = NetworkMeasurement::query()->where('test_session_id', $created->json('data.id'))->firstOrFail();
        $this->assertSame(2.4, $stored->http_response_time_variation_ms);
        $this->assertTrue($stored->http_response_time_variation_available);
    }

    public function test_wifi_fields_are_stored_when_measurements_consent_is_granted(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $this->grantMeasurementsConsent($user);
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = $this->wifiPayload();

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.wifi.available', true)
            ->assertJsonPath('data.wifi.rssi_dbm', -62)
            ->assertJsonPath('data.wifi.rssi_status', 'available')
            ->assertJsonPath('data.wifi.rssi_source', 'android_wifi_manager')
            ->assertJsonPath('data.wifi.link_speed_mbps', 144)
            ->assertJsonPath('data.wifi.frequency_mhz', 5180)
            ->assertJsonPath('data.wifi.band_ghz', 5)
            ->assertJsonPath('data.wifi.connection_state', 'connected')
            ->assertJsonPath('data.wifi.ssid_collected', false)
            ->assertJsonPath('data.wifi.bssid_collected', false);

        $this->assertDatabaseMissing('wifi_measurements', [
            'test_session_id' => $created->json('data.id'),
            'ssid_collected' => true,
        ]);
    }

    public function test_wifi_unavailable_does_not_block_measurement_storage(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $this->grantMeasurementsConsent($user);
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = [
            'available' => false,
            'collection_status' => 'permission_denied',
            'connection_state' => 'unknown',
            'connection_state_status' => 'permission_denied',
            'connection_state_source' => 'android_connectivity_manager',
            'rssi_status' => 'permission_denied',
            'link_speed_status' => 'permission_denied',
            'frequency_status' => 'permission_denied',
            'band_status' => 'permission_denied',
            'ssid_collected' => false,
        ];

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.measurement.download_mbps', 12.5)
            ->assertJsonPath('data.wifi.available', false)
            ->assertJsonPath('data.wifi.collection_status', 'permission_denied')
            ->assertJsonPath('data.wifi.rssi_dbm', null);
    }

    public function test_wifi_values_are_not_stored_without_measurements_consent(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = $this->wifiPayload();

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.wifi.available', false)
            ->assertJsonPath('data.wifi.collection_status', 'consent_not_granted')
            ->assertJsonPath('data.wifi.rssi_dbm', null)
            ->assertJsonPath('data.wifi.link_speed_mbps', null);

        $wifi = WifiMeasurement::query()->where('test_session_id', $created->json('data.id'))->firstOrFail();
        $this->assertNull($wifi->rssi_dbm);
        $this->assertSame('consent_not_granted', $wifi->rssi_status);
    }

    public function test_ssid_and_bssid_are_rejected(): void
    {
        $user = User::factory()->withRole('subscriber')->create();
        $this->grantMeasurementsConsent($user);
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = $this->wifiPayload();
        $payload['wifi']['ssid'] = 'MaisonDemo';

        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');

        $payload['wifi'] = $this->wifiPayload();
        $payload['wifi']['bssid'] = '00:11:22:33:44:55';
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertStatus(422);

        $payload['wifi'] = $this->wifiPayload();
        $payload['wifi']['ssid_collected'] = true;
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)
            ->assertStatus(422);
    }

    public function test_wifi_of_another_subscriber_is_not_visible(): void
    {
        $owner = User::factory()->withRole('subscriber')->create();
        $other = User::factory()->withRole('subscriber')->create();
        $this->grantMeasurementsConsent($owner);
        Sanctum::actingAs($owner);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $payload = $this->resultPayload($created->json('data.server.id'), $created->json('data.measurement_token'));
        $payload['wifi'] = $this->wifiPayload();
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', $payload)->assertOk();

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/tests/'.$created->json('data.id'))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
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

    private function grantMeasurementsConsent(User $user): void
    {
        UserConsent::query()->updateOrCreate(
            ['user_id' => $user->id, 'consent_type' => 'measurements'],
            ['granted' => true, 'granted_at' => now(), 'source' => 'test'],
        );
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

    /**
     * @return array<string, mixed>
     */
    private function wifiPayload(): array
    {
        return [
            'available' => true,
            'collection_status' => 'collected',
            'connection_state' => 'connected',
            'connection_state_status' => 'available',
            'connection_state_source' => 'android_connectivity_manager',
            'rssi_dbm' => -62,
            'rssi_status' => 'available',
            'rssi_source' => 'android_wifi_manager',
            'link_speed_mbps' => 144,
            'link_speed_status' => 'available',
            'link_speed_source' => 'android_wifi_manager',
            'frequency_mhz' => 5180,
            'frequency_status' => 'available',
            'frequency_source' => 'android_wifi_manager',
            'band_ghz' => 5,
            'band_status' => 'available',
            'band_source' => 'android_wifi_manager',
            'ssid_collected' => false,
            'bssid_collected' => false,
        ];
    }
}
