<?php

namespace Tests\Feature;

use App\Models\GeographicZone;
use App\Models\ReportAttachment;
use App\Models\TestServer;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReportConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
        $this->seedRoles();
        TestServer::query()->create([
            'name' => 'Serveur de mesure prototype local',
            'base_url' => 'http://127.0.0.1:8085',
            'is_active' => true,
            'is_simulated' => false,
        ]);
    }

    public function test_two_simultaneous_creates_on_the_same_session_yield_one_201_and_one_409(): void
    {
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-CONC',
            'name' => 'Zone concurrence fictive',
            'is_simulated' => true,
        ]);
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);
        UserConsent::query()->create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'granted' => true,
            'granted_at' => now(),
            'source' => 'test',
        ]);
        UserConsent::query()->create([
            'user_id' => $user->id,
            'consent_type' => 'measurements',
            'granted' => true,
            'granted_at' => now(),
            'source' => 'test',
        ]);

        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/tests')->assertCreated();
        $this->postJson('/api/v1/tests/'.$created->json('data.id').'/results', [
            'started_at' => now()->subSeconds(12)->utc()->toIso8601String(),
            'finished_at' => now()->utc()->toIso8601String(),
            'server_id' => $created->json('data.server.id'),
            'measurement_token' => $created->json('data.measurement_token'),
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
                'app_version' => '0.5.0',
            ],
        ])->assertOk();

        $token = $user->createToken('concurrency')->plainTextToken;
        $sessionId = $created->json('data.id');
        $script = base_path('tests/Support/concurrent_report_create.php');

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
        $first = new Process([PHP_BINARY, $script, $token, $sessionId, 'wifi'], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, $token, $sessionId, 'wifi'], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $statuses = [
            (int) substr($first->getOutput(), 0, 3),
            (int) substr($second->getOutput(), 0, 3),
        ];
        sort($statuses);

        $this->assertSame([201, 409], $statuses, $first->getOutput()."\n".$second->getOutput()."\n".$first->getErrorOutput()."\n".$second->getErrorOutput());
        $this->assertSame(1, UserReport::query()->where('test_session_id', $sessionId)->count());
    }

    public function test_two_simultaneous_uploads_around_the_three_file_limit_keep_at_most_three_files(): void
    {
        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-ATT',
            'name' => 'Zone pieces jointes fictive',
            'is_simulated' => true,
        ]);
        $user = User::factory()->withRole('subscriber')->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);
        UserConsent::query()->create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'granted' => true,
            'granted_at' => now(),
            'source' => 'test',
        ]);

        Sanctum::actingAs($user);
        $reportId = $this->postJson('/api/v1/reports', [
            'category' => 'autre',
            'description' => 'Signalement pour concurrence des pieces jointes.',
        ])->assertCreated()->json('data.id');

        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==');
        foreach (['un.jpg', 'deux.jpg'] as $name) {
            $this->post('/api/v1/reports/'.$reportId.'/attachments', [
                'file' => UploadedFile::fake()->createWithContent($name, $jpeg ?: ''),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $token = $user->createToken('attachment-concurrency')->plainTextToken;
        $script = base_path('tests/Support/concurrent_attachment_upload.php');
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
            'FILESYSTEM_DISK' => 'local',
            'MEASUREMENT_TOKEN_SECRET' => 'phpunit-measurement-secret-local-only',
        ];
        $first = new Process([PHP_BINARY, $script, $token, $reportId], base_path(), $env);
        $second = new Process([PHP_BINARY, $script, $token, $reportId], base_path(), $env);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();

        $statuses = [
            (int) substr($first->getOutput(), 0, 3),
            (int) substr($second->getOutput(), 0, 3),
        ];
        sort($statuses);

        $this->assertSame([201, 422], $statuses, $first->getOutput()."\n".$second->getOutput()."\n".$first->getErrorOutput()."\n".$second->getErrorOutput());
        $this->assertSame(3, ReportAttachment::query()->where('user_report_id', $reportId)->count());
        $this->assertCount(3, Storage::disk('local')->allFiles('reports/'.$reportId));
    }
}
