<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'api_version' => (string) config('moov.api_version'),
            'app_version' => (string) config('moov.app_version'),
            'phase' => 5,
            'auth' => 'sanctum',
            'auth_modes' => [
                'mobile' => 'bearer_token',
                'dashboard' => 'spa_cookie',
            ],
            'demo_mode' => (bool) config('moov.demo_mode'),
            'simulation_notice' => 'Prototype de démonstration. Aucune intégration aux systèmes de Moov Africa.',
        ]);
    }
}
