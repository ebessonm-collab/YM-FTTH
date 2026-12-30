<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TestServer;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTestServerController extends Controller
{
    public function index(): JsonResponse
    {
        $servers = TestServer::query()->orderBy('name')->get()->map(fn (TestServer $server) => $this->payload($server));

        return ApiResponse::success($servers);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'url', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $server = TestServer::query()->create([
            'name' => $validated['name'],
            'base_url' => rtrim($validated['base_url'], '/'),
            'is_active' => $validated['is_active'] ?? true,
            'is_simulated' => false,
        ]);

        AuditLogger::record('test_server.created', $request->user(), TestServer::class, $server->id, [
            'base_url' => $server->base_url,
        ], $request);

        return ApiResponse::success($this->payload($server), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TestServer $server): array
    {
        return [
            'id' => $server->id,
            'name' => $server->name,
            'base_url' => $server->base_url,
            'is_active' => $server->is_active,
            'is_simulated' => $server->is_simulated,
        ];
    }
}
