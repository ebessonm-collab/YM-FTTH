<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Models\ReportAttachment;
use App\Models\UserReport;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IsolationController extends Controller
{
    public function reports(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = UserReport::query()->orderByDesc('created_at');

        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_ANY)) {
            $reports = $query->limit(50)->get();
        } elseif ($user->hasPermission(PermissionCatalog::REPORTS_READ_SELF)) {
            $reports = $query->where('user_id', $user->id)->limit(50)->get();
        } else {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        return ApiResponse::success($reports->map(fn (UserReport $report) => $this->reportPayload($user, $report))->values());
    }

    public function showReport(Request $request, UserReport $report): JsonResponse
    {
        if (! Gate::forUser($request->user())->allows('view', $report)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success($this->reportPayload($request->user(), $report));
    }

    public function showAttachment(Request $request, UserReport $report, ReportAttachment $attachment): JsonResponse
    {
        if ($attachment->user_report_id !== $report->id) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        if (! Gate::forUser($request->user())->allows('viewAttachment', $attachment)) {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        return ApiResponse::success([
            'id' => $attachment->id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => $attachment->size_bytes,
        ]);
    }

    public function publishedIncidents(Request $request, GeographicZone $zone): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('profile');

        if ($user->hasPermission(PermissionCatalog::INCIDENTS_READ)) {
            // Les équipes autorisées peuvent consulter une zone demandée.
        } elseif ($user->hasPermission(PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE)) {
            if ($user->profile?->geographic_zone_id !== $zone->id) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
        } else {
            return ApiResponse::error('forbidden', 'Accès interdit.', 403);
        }

        $incidents = Incident::query()
            ->where('geographic_zone_id', $zone->id)
            ->where('is_published', true)
            ->orderByDesc('published_at')
            ->get()
            ->filter(fn (Incident $incident) => Gate::forUser($user)->allows('viewPublished', $incident))
            ->map(fn (Incident $incident) => [
                'id' => $incident->id,
                'title' => $incident->title,
                'status' => $incident->status,
                'zone_id' => $incident->geographic_zone_id,
                'published_at' => optional($incident->published_at)?->toIso8601String(),
                'is_simulated' => $incident->is_simulated,
                'simulation_label' => $incident->is_simulated ? 'donnee_synthetique_demonstration' : null,
            ])
            ->values();

        return ApiResponse::success($incidents);
    }

    /**
     * @return array<string, mixed>
     */
    private function reportPayload($user, UserReport $report): array
    {
        $report->loadMissing(['comments', 'attachments']);

        $canReadInternal = $user->hasPermission(PermissionCatalog::REPORTS_READ_ANY);
        $comments = $report->comments
            ->filter(fn ($comment) => $canReadInternal || ! $comment->is_internal)
            ->map(fn ($comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'is_internal' => $comment->is_internal,
            ])
            ->values();

        return [
            'id' => $report->id,
            'category' => $report->category,
            'description' => $report->description,
            'status' => $report->status,
            'is_simulated' => $report->is_simulated,
            'comments' => $comments,
            'attachments' => $report->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
            ])->values(),
        ];
    }
}
