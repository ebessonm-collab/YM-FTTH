<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\HealthChecker;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(HealthChecker $healthChecker): JsonResponse
    {
        $payload = $healthChecker->check();
        $status = $payload['status'] === 'ok' ? 200 : 503;

        return ApiResponse::success($payload, $status);
    }
}
