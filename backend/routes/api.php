<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MetaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)
        ->middleware('throttle:health')
        ->name('api.v1.health');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/meta', MetaController::class)->name('api.v1.meta');
    });
});
