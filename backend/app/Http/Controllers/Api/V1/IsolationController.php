<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GeographicZone;
use App\Models\Incident;
use App\Support\ApiResponse;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IsolationController extends Controller
{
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
}
