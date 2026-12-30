<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Modules\Correlation\AlertPresenter;
use App\Modules\Correlation\AlertQualificationService;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OperatorAlertController extends Controller
{
    public function __construct(
        private readonly AlertPresenter $presenter,
        private readonly AlertQualificationService $qualification,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('profile');
        $canAll = $user->hasPermission(PermissionCatalog::ALERTS_READ_ALL);
        $canZone = $user->hasPermission(PermissionCatalog::ALERTS_READ) || $user->hasPermission(PermissionCatalog::ALERTS_READ_ZONE);

        if (! $canAll && ! $canZone) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Alert::query()->with(['zone', 'observations'])->orderByDesc('created_at');

        if (! $canAll) {
            $zoneId = $user->profile?->geographic_zone_id;
            if ($zoneId === null) {
                return ApiResponse::success([]);
            }
            $query->where('geographic_zone_id', $zoneId);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $page = $query->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            collect($page->items())->map(fn (Alert $alert) => $this->presenter->present($alert))->values(),
            200,
            [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function show(Request $request, string $alert): JsonResponse
    {
        $model = Alert::query()->whereKey($alert)->first();
        if ($model === null || ! Gate::forUser($request->user())->allows('view', $model)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success($this->presenter->present($model, true));
    }

    public function confirm(Request $request, string $alert): JsonResponse
    {
        $model = Alert::query()->whereKey($alert)->first();
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->qualification->confirm($request->user(), $model, $validated['comment'] ?? null);
    }

    public function reject(Request $request, string $alert): JsonResponse
    {
        $model = Alert::query()->whereKey($alert)->first();
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->qualification->reject(
            $request->user(),
            $model,
            $validated['reason'],
            $validated['comment'] ?? null,
        );
    }
}
