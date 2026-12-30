<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TestSession;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorTestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('profile');
        $canAll = $user->hasPermission(PermissionCatalog::DIAGNOSIS_READ_ALL);
        $canZone = $user->hasPermission(PermissionCatalog::TESTS_READ_ZONE)
            || $user->hasPermission(PermissionCatalog::DIAGNOSIS_READ_ZONE);

        if (! $canAll && ! $canZone) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'zone_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'conclusion_code' => ['nullable', 'string'],
            'diagnostic_status' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = TestSession::query()->with('diagnosisRun')->orderByDesc('created_at');

        if ($canAll) {
            if (! empty($validated['zone_id'])) {
                $query->where('geographic_zone_id', $validated['zone_id']);
            }
        } else {
            $zoneId = $user->profile?->geographic_zone_id;
            if ($zoneId === null) {
                return ApiResponse::success([], 200, ['page' => 1, 'per_page' => 20, 'total' => 0]);
            }
            if (! empty($validated['zone_id']) && $validated['zone_id'] !== $zoneId) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
            $query->where('geographic_zone_id', $zoneId);
        }

        if (! empty($validated['from'])) {
            $query->where('created_at', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->where('created_at', '<=', $validated['to']);
        }
        if (! empty($validated['conclusion_code'])) {
            $query->whereHas('diagnosisRun', fn ($run) => $run->where('conclusion_code', $validated['conclusion_code']));
        }
        if (! empty($validated['diagnostic_status'])) {
            $query->whereHas('diagnosisRun', fn ($run) => $run->where('diagnostic_status', $validated['diagnostic_status']));
        }

        $page = $query->paginate((int) ($validated['per_page'] ?? 20));

        $items = collect($page->items())->map(function (TestSession $session) {
            $run = $session->diagnosisRun;

            return [
                'id' => $session->id,
                'zone_id' => $session->geographic_zone_id,
                'created_at' => optional($session->created_at)?->toIso8601String(),
                'status' => $session->status,
                'conclusion_code' => $run?->conclusion_code,
                'confidence' => $run?->confidence,
                'packet_loss_label' => 'non disponible',
            ];
        })->values();

        return ApiResponse::success($items, 200, [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }
}
