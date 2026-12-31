<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Incident;
use App\Modules\Incidents\IncidentPresenter;
use App\Modules\Incidents\IncidentService;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OperatorIncidentController extends Controller
{
    public function __construct(
        private readonly IncidentPresenter $presenter,
        private readonly IncidentService $incidents,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('profile');
        $canAll = $user->hasPermission(PermissionCatalog::INCIDENTS_READ_ALL);
        $canRead = $user->hasPermission(PermissionCatalog::INCIDENTS_READ);

        if (! $canAll && ! $canRead) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Incident::query()->with('zone')->orderByDesc('created_at');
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
            collect($page->items())->map(fn (Incident $incident) => $this->presenter->present($incident))->values(),
            200,
            [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function show(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success($this->presenter->present($model, true));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'geographic_zone_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:180'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'is_simulated' => ['prohibited'],
        ]);

        return $this->incidents->createManual(
            $request->user(),
            $validated['geographic_zone_id'],
            $validated['title'],
            $validated['summary'] ?? null,
        );
    }

    public function transform(Request $request, string $alert): JsonResponse
    {
        $model = Alert::query()->whereKey($alert)->first();
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->incidents->transform(
            $request->user(),
            $model,
            $validated['title'],
            $validated['summary'] ?? null,
        );
    }

    public function assign(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        $validated = $request->validate([
            'assigned_to' => ['required', 'integer'],
        ]);

        return $this->incidents->assign($request->user(), $model, (int) $validated['assigned_to']);
    }

    public function comment(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        return $this->incidents->comment($request->user(), $model, $validated['body']);
    }

    public function transition(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        $validated = $request->validate([
            'status' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->incidents->transition(
            $request->user(),
            $model,
            $validated['status'],
            $validated['reason'] ?? null,
        );
    }

    public function publish(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $this->incidents->publish($request->user(), $model);
    }

    public function unpublish(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $this->incidents->unpublish($request->user(), $model);
    }

    public function linkReport(Request $request, string $incident): JsonResponse
    {
        $model = $this->visible($request, $incident);
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }
        $validated = $request->validate([
            'user_report_id' => ['required', 'uuid'],
        ]);

        return $this->incidents->linkReport($request->user(), $model, $validated['user_report_id']);
    }

    private function visible(Request $request, string $incident): ?Incident
    {
        $model = Incident::query()->whereKey($incident)->first();
        if ($model === null || ! Gate::forUser($request->user())->allows('view', $model)) {
            return null;
        }

        return $model;
    }
}
