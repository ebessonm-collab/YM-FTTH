<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReportAttachment;
use App\Models\UserReport;
use App\Modules\Reports\ReportAccess;
use App\Modules\Reports\ReportCatalog;
use App\Modules\Reports\ReportPresenter;
use App\Modules\Reports\ReportService;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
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
        $query = UserReport::query()->orderByDesc('created_at');

        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_ALL)) {
            $reports = $query->limit(50)->get();
        } elseif ($user->hasPermission(PermissionCatalog::REPORTS_READ_ZONE)) {
            $zoneId = $user->profile?->geographic_zone_id;
            $reports = $zoneId === null
                ? collect()
                : $query->where('zone_assignment', 'affecte')->where('geographic_zone_id', $zoneId)->limit(50)->get();
        } elseif ($user->hasPermission(PermissionCatalog::REPORTS_READ_SELF)) {
            $reports = $query->where('user_id', $user->id)->limit(50)->get();
        } else {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        return ApiResponse::success(
            $reports->map(fn (UserReport $report) => $this->presenter->present($user, $report))->values()
        );
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission(PermissionCatalog::REPORTS_CREATE_SELF)) {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(ReportCatalog::CATEGORIES)],
            'description' => ['required', 'string', 'min:8', 'max:4000'],
            'test_session_id' => ['nullable', 'uuid'],
        ]);

        if (preg_match('/fibre coup[eé]e/iu', $validated['description']) === 1) {
            return ApiResponse::error('validation_failed', 'Les données envoyées sont invalides.', 422, [
                'description' => ['La description ne peut pas affirmer une coupure de fibre.'],
            ]);
        }

        return $this->reports->create($request->user(), $validated);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null || ! $this->access->canView($request->user(), $model)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success($this->presenter->present($request->user(), $model, true));
    }

    public function comment(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null || ! $this->access->canView($request->user(), $model)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        return $this->reports->addComment(
            $request->user(),
            $model,
            $validated['body'],
            (bool) ($validated['is_internal'] ?? false),
        );
    }

    public function storeAttachment(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null || $model->user_id !== $request->user()->id) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        $request->validate([
            'file' => ['required', 'file'],
        ]);

        return $this->reports->addAttachment($request->user(), $model, $request->file('file'));
    }

    public function downloadAttachment(Request $request, string $report, string $attachment): StreamedResponse|JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        $file = ReportAttachment::query()->whereKey($attachment)->first();
        if ($model === null || $file === null || $file->user_report_id !== $model->id || ! $this->access->canView($request->user(), $model)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        if (! Storage::disk($file->disk)->exists($file->path)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return Storage::disk($file->disk)->download(
            $file->path,
            $file->original_name,
            ['Content-Type' => $file->detected_mime ?: $file->mime_type ?: 'application/octet-stream'],
        );
    }

    public function reopen(Request $request, string $report): JsonResponse
    {
        $model = UserReport::query()->whereKey($report)->first();
        if ($model === null || $model->user_id !== $request->user()->id) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return $this->reports->reopen($request->user(), $model);
    }
}
