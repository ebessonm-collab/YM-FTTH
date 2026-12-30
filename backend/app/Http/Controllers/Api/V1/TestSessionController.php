<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NetworkMeasurement;
use App\Models\TestServer;
use App\Models\TestSession;
use App\Models\WifiMeasurement;
use App\Services\MeasurementTokenService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

class TestSessionController extends Controller
{
    public function __construct(private readonly MeasurementTokenService $tokens)
    {
    }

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

        $zoneId = $validated['zone_id'] ?? $user->profile?->geographic_zone_id;

        $session = TestSession::query()->create([
            'user_id' => $user->id,
            'test_server_id' => $server->id,
            'geographic_zone_id' => $zoneId,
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
            ->with(['server', 'networkMeasurement', 'wifiMeasurement'])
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
            'network.jitter_ms' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'network.jitter_available' => ['required', 'boolean'],
            'network.packet_loss_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'network.packet_loss_available' => ['required', 'boolean'],
            'network.packet_loss_unavailable_reason' => ['nullable', 'string', 'max:80'],
            'network.server_response_quality' => ['nullable', 'string', 'max:30'],
            'wifi' => ['nullable', 'array'],
            'wifi.available' => ['nullable', 'boolean'],
            'wifi.rssi_dbm' => ['nullable', 'integer', 'min:-120', 'max:0'],
            'wifi.band_ghz' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'wifi.ssid_collected' => ['nullable', 'boolean'],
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

        $network = $validated['network'];
        $packetLossAvailable = (bool) $network['packet_loss_available'];
        if (! $packetLossAvailable && array_key_exists('packet_loss_pct', $network) && $network['packet_loss_pct'] !== null) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.packet_loss_pct' => ['La perte de paquets ne peut pas être renseignée si elle n\'est pas disponible.'],
            ]);
        }
        if ($packetLossAvailable && ($network['packet_loss_pct'] ?? null) === null) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.packet_loss_pct' => ['Une valeur est requise lorsque la perte de paquets est disponible.'],
            ]);
        }

        $jitterAvailable = (bool) $network['jitter_available'];
        if (! $jitterAvailable && ($network['jitter_ms'] ?? null) !== null) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'network.jitter_ms' => ['Le jitter ne peut pas être renseigné s\'il n\'est pas disponible.'],
            ]);
        }

        DB::transaction(function () use ($session, $validated, $network, $packetLossAvailable, $jitterAvailable): void {
            NetworkMeasurement::query()->updateOrCreate(
                ['test_session_id' => $session->id],
                [
                    'download_mbps' => $network['download_mbps'],
                    'upload_mbps' => $network['upload_mbps'],
                    'rtt_ms' => $network['rtt_ms'],
                    'jitter_ms' => $jitterAvailable ? ($network['jitter_ms'] ?? null) : null,
                    'jitter_available' => $jitterAvailable,
                    'jitter_method' => $jitterAvailable ? 'http_rtt_mean_absolute_consecutive_difference' : null,
                    'packet_loss_pct' => $packetLossAvailable ? $network['packet_loss_pct'] : null,
                    'packet_loss_available' => $packetLossAvailable,
                    'packet_loss_unavailable_reason' => $packetLossAvailable
                        ? null
                        : ($network['packet_loss_unavailable_reason'] ?? 'http_tcp_cannot_establish_packet_loss'),
                    'server_response_quality' => $network['server_response_quality'] ?? 'ok',
                    'source' => 'prototype_measurement',
                    'is_simulated' => false,
                ],
            );

            $wifi = $validated['wifi'] ?? [];
            WifiMeasurement::query()->updateOrCreate(
                ['test_session_id' => $session->id],
                [
                    'available' => (bool) ($wifi['available'] ?? false),
                    'rssi_dbm' => $wifi['rssi_dbm'] ?? null,
                    'band_ghz' => $wifi['band_ghz'] ?? null,
                    'ssid_collected' => false,
                    'is_simulated' => false,
                ],
            );

            $session->forceFill([
                'status' => 'completed',
                'started_at' => $validated['started_at'],
                'finished_at' => $validated['finished_at'],
                'client_conditions' => $validated['conditions'] ?? null,
                'geographic_zone_id' => $validated['zone_id'] ?? $session->geographic_zone_id,
                'is_simulated' => false,
            ])->save();
        });

        AuditLogger::record('test_session.results_recorded', $request->user(), TestSession::class, $session->id, [
            'source' => 'prototype_measurement',
            'is_simulated' => false,
        ], $request);

        return ApiResponse::success($this->sessionPayload($session->fresh(['server', 'networkMeasurement', 'wifiMeasurement'])));
    }

    private function ownedSession(Request $request, string $id): TestSession|JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission(PermissionCatalog::TESTS_READ_SELF)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $session = TestSession::query()
            ->with(['server', 'networkMeasurement', 'wifiMeasurement'])
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if ($session === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $session;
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
                'jitter_ms' => $measurement->jitter_available ? $measurement->jitter_ms : null,
                'jitter_available' => $measurement->jitter_available,
                'jitter_method' => $measurement->jitter_method,
                'packet_loss_pct' => $measurement->packet_loss_available ? $measurement->packet_loss_pct : null,
                'packet_loss_available' => $measurement->packet_loss_available,
                'packet_loss_unavailable_reason' => $measurement->packet_loss_unavailable_reason,
                'packet_loss_label' => $measurement->packet_loss_available ? null : 'non disponible',
                'server_response_quality' => $measurement->server_response_quality,
                'source' => $measurement->source,
                'is_simulated' => $measurement->is_simulated,
                'disclaimer' => 'Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Ce n\'est pas une mesure officielle de Moov Africa.',
            ],
            'wifi' => $wifi === null ? null : [
                'available' => $wifi->available,
                'rssi_dbm' => $wifi->rssi_dbm,
                'band_ghz' => $wifi->band_ghz,
                'ssid_collected' => $wifi->ssid_collected,
            ],
            'diagnosis' => null,
            'diagnosis_notice' => 'Le diagnostic sera produit en Phase 4. Aucune conclusion n\'est établie à partir de cette seule mesure.',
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
