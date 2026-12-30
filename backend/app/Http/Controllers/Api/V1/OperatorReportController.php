<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserReport;
use App\Modules\Reports\ReportAccess;
use App\Modules\Reports\ReportCatalog;
use App\Modules\Reports\ReportPresenter;
use App\Modules\Reports\ReportService;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperatorReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportAccess $access,
        private readonly ReportPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('profile');
        $canAll = $user->hasPermission(PermissionCatalog::REPORTS_READ_ALL);
        $canZone = $user->hasPermission(PermissionCatalog::REPORTS_READ_ZONE);

        if (! $canAll && ! $canZone) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'zone_assignment' => ['nullable', 'in:affecte,non_affecte'],
            'status' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = UserReport::query()->orderByDesc('created_at');

        if (($validated['zone_assignment'] ?? null) === 'non_affecte') {
            if (! $canAll) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
            $query->where('zone_assignment', 'non_affecte');
        } elseif ($canAll) {
            if (($validated['zone_assignment'] ?? null) === 'affecte') {
                $query->where('zone_assignment', 'affecte');
            }
        } else {
            $zoneId = $user->profile?->geographic_zone_id;
            if ($zoneId === null) {
                return ApiResponse::success([]);
            }
            $query->where('zone_assignment', 'affecte')->where('geographic_zone_id', $zoneId);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $page = $query->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            collect($page->items())->map(fn (UserReport $report) => $this->presenter->present($user, $report))->values(),
            200,
            [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function update(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null || ! $this->access->canView($request->user(), $model)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'qualified_category' => ['nullable', 'string', Rule::in(ReportCatalog::CATEGORIES)],
            'priority' => ['nullable', 'string', Rule::in(ReportCatalog::PRIORITIES)],
            'internal_comment' => ['nullable', 'string', 'max:2000'],
            'request_info' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->reports->qualify($request->user(), $model, $validated);
    }

    public function assignZone(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'zone_id' => ['required', 'uuid'],
        ]);

        return $this->reports->assignZone($request->user(), $model, $validated['zone_id']);
    }
}
