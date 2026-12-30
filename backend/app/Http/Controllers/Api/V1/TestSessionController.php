<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Modules\Diagnosis\DiagnosisRunner;
use App\Services\MeasurementTokenService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\PermissionCatalog;
use App\Support\WifiMeasurementRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

class TestSessionController extends Controller
{
    public function __construct(
        private readonly MeasurementTokenService $tokens,
        private readonly WifiMeasurementRecorder $wifiRecorder,
        private readonly DiagnosisRunner $diagnosisRunner,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission(PermissionCatalog::TESTS_CREATE_SELF)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'zone_id' => ['nullable', 'uuid', Rule::exists('geographic_zones', 'id')],
        ]);

        $server = TestServer::query()->where('is_active', true)->orderBy('created_at')->first();
        if ($server === null) {
            return ApiResponse::error(
                'measurement_server_unavailable',
                'Aucun serveur de mesure actif n\'est configuré.',
                503,
            );
        }

        $zone = $this->resolveSessionZone($user->profile?->geographic_zone_id, $validated['zone_id'] ?? null);

        $session = TestSession::query()->create([
            'user_id' => $user->id,
            'test_server_id' => $server->id,
            'geographic_zone_id' => $zone['zone_id'],
            'zone_source' => $zone['source'],
            'status' => 'created',
            'is_simulated' => false,
        ]);

        try {
            $issued = $this->tokens->issue($session);
        } catch (RuntimeException) {
            $session->delete();

            return ApiResponse::error(
                'measurement_server_unavailable',
                'Le secret de mesure n\'est pas configuré.',
                503,
            );
        }

        $session->forceFill([
            'measurement_token_hash' => $issued['hash'],
            'measurement_token_jti' => $issued['jti'],
            'expires_at' => $issued['expires_at'],
        ])->save();

        AuditLogger::record('test_session.created', $user, TestSession::class, $session->id, [
            'server_id' => $server->id,
        ], $request);

        return ApiResponse::success($this->sessionPayload($session->fresh(['server', 'networkMeasurement', 'wifiMeasurement']), $issued['token']), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission(PermissionCatalog::TESTS_READ_SELF)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $query = TestSession::query()
            ->with(['server', 'networkMeasurement', 'wifiMeasurement', 'diagnosisRun'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if (! empty($validated['from'])) {
            $query->where('created_at', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->where('created_at', '<=', $validated['to']);
        }

        $page = $query->paginate($perPage);

        return ApiResponse::success(
            collect($page->items())->map(fn (TestSession $session) => $this->sessionPayload($session))->values(),
            200,
            [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $session = $this->ownedSession($request, $id);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        return ApiResponse::success($this->sessionPayload($session));
    }

    public function storeResults(Request $request, string $id): JsonResponse
    {
        $session = $this->ownedSession($request, $id);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        $validated = $request->validate([
            'started_at' => ['required', 'date'],
            'finished_at' => ['required', 'date', 'after_or_equal:started_at'],
            'server_id' => ['required', 'uuid'],
            'measurement_token' => ['required', 'string'],
            'network' => ['required', 'array'],
            'network.download_mbps' => ['required', 'numeric', 'min:0', 'max:10000'],
            'network.upload_mbps' => ['required', 'numeric', 'min:0', 'max:10000'],
            'network.rtt_ms' => ['required', 'numeric', 'min:0', 'max:10000'],
            'network.http_response_time_variation_ms' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'network.http_response_time_variation_available' => ['required_without:network.jitter_available', 'boolean'],
            'network.jitter_ms' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'network.jitter_available' => ['nullable', 'boolean'],
            'network.packet_loss_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'network.packet_loss_available' => ['required', 'boolean'],
            'network.packet_loss_unavailable_reason' => ['nullable', 'string', 'max:80'],
            'network.server_response_quality' => ['nullable', 'string', 'max:30'],
            'network.measurement_server_status' => ['nullable', 'string', 'in:ok,degraded,unavailable,unknown'],
            'network.measurement_server_status_source' => ['nullable', 'string', 'max:60'],
            'device_id' => ['nullable', 'uuid'],
            'wifi' => ['nullable', 'array'],
            'wifi.available' => ['nullable', 'boolean'],
            'wifi.collection_status' => ['nullable', 'string', 'max:40'],
            'wifi.connection_state' => ['nullable', 'string', 'max:40'],
            'wifi.connection_state_status' => ['nullable', 'string', 'max:40'],
            'wifi.connection_state_source' => ['nullable', 'string', 'max:60'],
            'wifi.rssi_dbm' => ['nullable', 'integer', 'min:-120', 'max:0'],
            'wifi.rssi_status' => ['nullable', 'string', 'max:40'],
            'wifi.rssi_source' => ['nullable', 'string', 'max:60'],
            'wifi.link_speed_mbps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'wifi.link_speed_status' => ['nullable', 'string', 'max:40'],
            'wifi.link_speed_source' => ['nullable', 'string', 'max:60'],
            'wifi.frequency_mhz' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'wifi.frequency_status' => ['nullable', 'string', 'max:40'],
            'wifi.frequency_source' => ['nullable', 'string', 'max:60'],
            'wifi.band_ghz' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'wifi.band_status' => ['nullable', 'string', 'max:40'],
            'wifi.band_source' => ['nullable', 'string', 'max:60'],
            'wifi.ssid_collected' => ['nullable', 'boolean'],
            'wifi.bssid_collected' => ['nullable', 'boolean'],
            'wifi.ssid' => ['nullable'],
            'wifi.bssid' => ['nullable'],
            'conditions' => ['nullable', 'array'],
            'conditions.connection_type' => ['nullable', 'string', 'max:30'],
            'conditions.app_version' => ['nullable', 'string', 'max:30'],
            'zone_id' => ['nullable', 'uuid', Rule::exists('geographic_zones', 'id')],
        ]);

        if ($validated['server_id'] !== $session->test_server_id) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'server_id' => ['Le serveur ne correspond pas à la session.'],
            ]);
        }

        if ($session->status === 'completed' && $session->networkMeasurement !== null) {
            return ApiResponse::success($this->sessionPayload($session));
        }

        if ($session->isExpired()) {
            $session->forceFill(['status' => 'expired'])->save();

            return ApiResponse::error('measurement_session_expired', 'La session de mesure a expiré.', 409);
        }

        try {
            $claims = $this->tokens->parse($validated['measurement_token']);
        } catch (RuntimeException $e) {
            $code = $e->getMessage() === 'jeton_expire' ? 'measurement_session_expired' : 'unauthenticated';
            $message = $e->getMessage() === 'jeton_expire'
                ? 'Jeton de mesure expiré.'
                : 'Jeton de mesure invalide.';
            $status = $e->getMessage() === 'jeton_expire' ? 409 : 401;

            return ApiResponse::error($code, $message, $status);
        }

        if (($claims['sid'] ?? null) !== $session->id || $this->tokens->hash($validated['measurement_token']) !== $session->measurement_token_hash) {
            return ApiResponse::error('unauthenticated', 'Jeton de mesure invalide.', 401);
        }

        $network = $this->normalizeNetwork($validated['network']);
        $packetLossAvailable = (bool) $network['packet_loss_available'];
        if ($packetLossAvailable) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.packet_loss_available' => ['La perte de paquets reste non disponible tant qu\'une méthode UDP ou ICMP fiable n\'est pas implémentée. Elle ne peut pas être déduite des échanges HTTP/TCP.'],
            ]);
        }
        if (array_key_exists('packet_loss_pct', $network) && $network['packet_loss_pct'] !== null) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.packet_loss_pct' => ['La perte de paquets ne peut pas être renseignée si elle n\'est pas disponible.'],
            ]);
        }

        $variationAvailable = (bool) $network['http_response_time_variation_available'];
        if (! $variationAvailable && ($network['http_response_time_variation_ms'] ?? null) !== null) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.http_response_time_variation_ms' => ['La variation du temps de réponse HTTP ne peut pas être renseignée si elle n\'est pas disponible.'],
            ]);
        }

        $wifiPayload = $this->wifiRecorder->normalize($request->user(), $request->input('wifi', []) ?? []);
        $serverStatus = $this->recordedServerStatus($network);
        $deviceId = $this->ownedDeviceId($request->user()->id, $validated['device_id'] ?? null);

        DB::transaction(function () use ($session, $validated, $network, $variationAvailable, $wifiPayload, $serverStatus, $deviceId): void {
            NetworkMeasurement::query()->updateOrCreate(
                ['test_session_id' => $session->id],
                [
                    'download_mbps' => $network['download_mbps'],
                    'upload_mbps' => $network['upload_mbps'],
                    'rtt_ms' => $network['rtt_ms'],
                    'http_response_time_variation_ms' => $variationAvailable ? ($network['http_response_time_variation_ms'] ?? null) : null,
                    'http_response_time_variation_available' => $variationAvailable,
                    'http_response_time_variation_method' => $variationAvailable ? 'http_response_time_mean_absolute_consecutive_difference' : null,
                    'packet_loss_pct' => null,
                    'packet_loss_available' => false,
                    'packet_loss_unavailable_reason' => $network['packet_loss_unavailable_reason'] ?? 'http_tcp_cannot_establish_packet_loss',
                    'server_response_quality' => $serverStatus['status'],
                    'measurement_server_status' => $serverStatus['status'],
                    'measurement_server_status_source' => $serverStatus['source'],
                    'source' => 'prototype_measurement',
                    'is_simulated' => false,
                ],
            );

            $this->wifiRecorder->persist($session->id, $wifiPayload);

            $zoneUpdate = [];
            if (array_key_exists('zone_id', $validated) && $validated['zone_id'] !== null) {
                $zoneUpdate = [
                    'geographic_zone_id' => $validated['zone_id'],
                    'zone_source' => 'client',
                ];
            }

            $session->forceFill([
                'status' => 'completed',
                'started_at' => $validated['started_at'],
                'finished_at' => $validated['finished_at'],
                'client_conditions' => $validated['conditions'] ?? null,
                'device_id' => $deviceId ?? $session->device_id,
                'is_simulated' => false,
                ...$zoneUpdate,
            ])->save();
        });

        AuditLogger::record('test_session.results_recorded', $request->user(), TestSession::class, $session->id, [
            'source' => 'prototype_measurement',
            'is_simulated' => false,
        ], $request);

        $fresh = $session->fresh(['server', 'networkMeasurement', 'wifiMeasurement', 'diagnosisRun', 'user.profile']);
        $this->diagnosisRunner->runWithoutBlocking($fresh);

        return ApiResponse::success($this->sessionPayload($fresh->fresh(['server', 'networkMeasurement', 'wifiMeasurement', 'diagnosisRun'])));
    }

    /**
     * @return array{zone_id: ?string, source: string}
     */
    private function resolveSessionZone(?string $profileZoneId, mixed $clientZoneId): array
    {
        if (is_string($clientZoneId) && $clientZoneId !== '') {
            return ['zone_id' => $clientZoneId, 'source' => 'client'];
        }

        if (is_string($profileZoneId) && $profileZoneId !== '') {
            return ['zone_id' => $profileZoneId, 'source' => 'profile'];
        }

        return ['zone_id' => null, 'source' => 'none'];
    }

    private function ownedSession(Request $request, string $id): TestSession|JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission(PermissionCatalog::TESTS_READ_SELF)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $session = TestSession::query()
            ->with(['server', 'networkMeasurement', 'wifiMeasurement', 'diagnosisRun'])
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if ($session === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $session;
    }

    /**
     * @param  array<string, mixed>  $network
     * @return array{status: string, source: string|null}
     */
    private function recordedServerStatus(array $network): array
    {
        $status = $network['measurement_server_status'] ?? null;
        $source = $network['measurement_server_status_source'] ?? null;
        $allowed = ['ok', 'degraded', 'unavailable', 'unknown'];

        if ($source !== 'go_measurement_server' || ! is_string($status) || ! in_array($status, $allowed, true)) {
            return ['status' => 'unknown', 'source' => is_string($source) ? $source : null];
        }

        return ['status' => $status, 'source' => 'go_measurement_server'];
    }

    private function ownedDeviceId(int $userId, mixed $deviceId): ?string
    {
        if (! is_string($deviceId) || $deviceId === '') {
            return null;
        }

        $owned = Device::query()
            ->where('id', $deviceId)
            ->where('user_id', $userId)
            ->exists();

        return $owned ? $deviceId : null;
    }

    /**
     * @param  array<string, mixed>  $network
     * @return array<string, mixed>
     */
    private function normalizeNetwork(array $network): array
    {
        if (! array_key_exists('http_response_time_variation_available', $network) && array_key_exists('jitter_available', $network)) {
            $network['http_response_time_variation_available'] = $network['jitter_available'];
        }
        if (! array_key_exists('http_response_time_variation_ms', $network) && array_key_exists('jitter_ms', $network)) {
            $network['http_response_time_variation_ms'] = $network['jitter_ms'];
        }

        return $network;
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(TestSession $session, ?string $token = null): array
    {
        $measurement = $session->networkMeasurement;
        $wifi = $session->wifiMeasurement;
        $server = $session->server;

        $payload = [
            'id' => $session->id,
            'status' => $session->status,
            'is_simulated' => $session->is_simulated,
            'created_at' => $session->created_at?->utc()->toIso8601String(),
            'expires_at' => $session->expires_at?->utc()->toIso8601String(),
            'started_at' => $session->started_at?->utc()->toIso8601String(),
            'finished_at' => $session->finished_at?->utc()->toIso8601String(),
            'zone_id' => $session->geographic_zone_id,
            'device_id' => $session->device_id,
            'server' => $server === null ? null : [
                'id' => $server->id,
                'name' => $server->name,
                'base_url' => $server->base_url,
                'is_simulated' => $server->is_simulated,
            ],
            'measurement' => $measurement === null ? null : [
                'download_mbps' => $measurement->download_mbps,
                'upload_mbps' => $measurement->upload_mbps,
                'rtt_ms' => $measurement->rtt_ms,
                'http_response_time_variation_ms' => $measurement->http_response_time_variation_available ? $measurement->http_response_time_variation_ms : null,
                'http_response_time_variation_available' => $measurement->http_response_time_variation_available,
                'http_response_time_variation_method' => $measurement->http_response_time_variation_method,
                'http_response_time_variation_label' => 'variation du temps de réponse HTTP',
                'http_response_time_variation_notice' => 'Indicateur complémentaire issu de la variation des temps de réponse HTTP. Ce n\'est pas un jitter réseau au sens strict.',
                'packet_loss_pct' => null,
                'packet_loss_available' => false,
                'packet_loss_unavailable_reason' => $measurement->packet_loss_unavailable_reason ?? 'http_tcp_cannot_establish_packet_loss',
                'packet_loss_label' => 'non disponible',
                'server_response_quality' => $measurement->measurement_server_status ?? $measurement->server_response_quality,
                'measurement_server_status' => $measurement->measurement_server_status ?? 'unknown',
                'measurement_server_status_source' => $measurement->measurement_server_status_source,
                'source' => $measurement->source,
                'is_simulated' => $measurement->is_simulated,
                'disclaimer' => 'Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Ce n\'est pas une mesure officielle de Moov Africa.',
            ],
            'wifi' => $this->wifiRecorder->toApi($wifi),
            'diagnosis' => $session->diagnosisRun?->payload,
            'diagnosis_notice' => $session->diagnosisRun === null
                ? 'Aucun diagnostic n\'est encore enregistré pour cette session.'
                : 'Hypothèses de prototype, pas une confirmation de panne. Ce n\'est pas une mesure officielle de Moov Africa.',
        ];

        if ($token !== null) {
            $payload['measurement_token'] = $token;
            $payload['instructions'] = [
                'health_path' => '/health',
                'config_path' => '/config',
                'ping_path' => '/ping',
                'download_path' => '/download',
                'upload_path' => '/upload',
                'authorization' => 'Bearer <measurement_token>',
            ];
        }

        return $payload;
    }
}
