<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GeographicZone;
use App\Models\Role;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminCatalogController extends Controller
{
    public function roles(): JsonResponse
    {
        $roles = Role::query()->with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
            'name' => $role->name,
            'label' => $role->label,
            'permissions' => $role->permissions->pluck('name')->values(),
        ]);

        return ApiResponse::success($roles);
    }

    public function zones(): JsonResponse
    {
        $zones = GeographicZone::query()->orderBy('name')->get()->map(fn (GeographicZone $zone) => [
            'id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'is_simulated' => $zone->is_simulated,
            'simulation_label' => $zone->simulation_label,
        ]);

        return ApiResponse::success($zones);
    }

    public function storeZone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:geographic_zones,code'],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $zone = GeographicZone::query()->create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'is_simulated' => true,
            'simulation_label' => 'donnee_synthetique_demonstration',
        ]);

        DB::update(
            'UPDATE geographic_zones SET geom = ST_Multi(ST_GeomFromText(?, 4326)) WHERE id = ?',
            ['POLYGON((0 0, 0 0.1, 0.1 0.1, 0.1 0, 0 0))', $zone->id],
        );

        AuditLogger::record('admin.zone_created', $request->user(), GeographicZone::class, $zone->id);

        return ApiResponse::success([
            'id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'is_simulated' => true,
            'simulation_label' => $zone->simulation_label,
        ], 201);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));
        $paginator = AuditLog::query()->orderByDesc('id')->paginate($perPage);

        return ApiResponse::success(
            collect($paginator->items())->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'action' => $log->action,
                'auditable_type' => $log->auditable_type,
                'auditable_id' => $log->auditable_id,
                'request_id' => $log->request_id,
                'created_at' => optional($log->created_at)?->toIso8601String(),
            ])->values(),
            200,
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }
}
