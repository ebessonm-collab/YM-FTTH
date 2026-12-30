<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DiagnosisRun;
use App\Models\DiagnosisSetting;
use App\Models\TestSession;
use App\Modules\Diagnosis\DiagnosisRunner;
use App\Modules\Diagnosis\DiagnosisSettings;
use App\Modules\Diagnosis\DiagnosisSettingsValidator;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiagnosisController extends Controller
{
    public function __construct(private readonly DiagnosisRunner $runner) {}

    public function show(Request $request, string $id): JsonResponse
    {
        $session = $this->visibleSession($request, $id);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        if ($session->status !== 'completed') {
            return ApiResponse::error('conflict', 'Le diagnostic n\'est disponible qu\'après l\'enregistrement des résultats.', 409);
        }

        $run = $session->diagnosisRun;
        if ($run === null) {
            $run = $this->runner->runForSession($session);
        }

        if ($run === null) {
            return ApiResponse::error('internal_error', 'Le diagnostic n\'a pas pu être produit. La mesure reste enregistrée.', 500);
        }

        return ApiResponse::success($this->payload($run));
    }

    public function settings(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission(PermissionCatalog::DIAGNOSIS_SETTINGS_MANAGE)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $settings = DiagnosisSettings::fromConfig();

        return ApiResponse::success([
            'engine_version' => $settings->engineVersion,
            'ruleset_version' => $settings->rulesetVersion,
            'thresholds' => $settings->toArray(),
            'notice' => 'Seuils de prototype, non contractuels Moov Africa.',
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission(PermissionCatalog::DIAGNOSIS_SETTINGS_MANAGE)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'thresholds' => ['required', 'array'],
        ]);

        $result = (new DiagnosisSettingsValidator)->validate(
            $validated['thresholds'],
            DiagnosisSettings::fromConfig()->toArray(),
        );
        if (! $result['ok']) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, $result['errors'] ?? []);
        }

        foreach ($validated['thresholds'] as $key => $value) {
            DiagnosisSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) ($result['values'][$key] ?? $value)],
            );
        }

        AuditLogger::record('diagnosis_settings.updated', $request->user(), DiagnosisSetting::class, 'thresholds', [
            'keys' => array_keys($validated['thresholds']),
        ], $request);

        return $this->settings($request);
    }

    private function visibleSession(Request $request, string $id): TestSession|JsonResponse
    {
        $user = $request->user();
        $canReadSelf = $user->hasPermission(PermissionCatalog::TESTS_READ_SELF);
        $canReadAll = $user->hasPermission(PermissionCatalog::DIAGNOSIS_READ_ALL);
        $canReadZone = $user->hasPermission(PermissionCatalog::DIAGNOSIS_READ_ZONE);

        if (! $canReadSelf && ! $canReadAll && ! $canReadZone) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $query = TestSession::query()->with(['diagnosisRun.findings', 'diagnosisRun.recommendations', 'networkMeasurement', 'wifiMeasurement']);

        if ($canReadAll) {
            $session = $query->where('id', $id)->first();
        } elseif ($canReadZone) {
            $zoneId = $user->profile?->geographic_zone_id;
            $session = $zoneId === null
                ? null
                : $query->where('id', $id)->where('geographic_zone_id', $zoneId)->first();
        } else {
            $session = $query->where('id', $id)->where('user_id', $user->id)->first();
        }

        if ($session === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DiagnosisRun $run): array
    {
        if (is_array($run->payload) && $run->payload !== []) {
            return $run->payload;
        }

        return [
            'test_session_id' => $run->test_session_id,
            'diagnostic_status' => $run->diagnostic_status,
            'conclusion_code' => $run->conclusion_code,
            'conclusion_label' => $run->conclusion_label,
            'confidence' => $run->confidence,
            'engine_version' => $run->engine_version,
            'ruleset_version' => $run->ruleset_version,
            'packet_loss_available' => false,
            'packet_loss_label' => 'non disponible',
            'measurement_server_status' => $run->measurement_server_status,
            'hypotheses' => $run->findings->map(fn ($finding) => [
                'code' => $finding->code,
                'label' => $finding->label,
                'confidence' => $finding->confidence,
                'evidence' => $finding->evidence ?? [],
            ])->values()->all(),
            'limitations' => $run->limitations ?? [],
            'observed_values' => $run->observed_values ?? [],
            'recommendations' => $run->recommendations->map(fn ($item) => [
                'code' => $item->code,
                'body' => $item->body,
            ])->values()->all(),
            'disclaimer' => $run->disclaimer,
        ];
    }
}
