<?php

use App\Http\Controllers\Api\V1\AdminCatalogController;
use App\Http\Controllers\Api\V1\AdminTestServerController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DiagnosisController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IsolationController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\TestSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)
        ->middleware('throttle:health')
        ->name('api.v1.health');

    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth-register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth-password');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:auth-password');
    Route::get('/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:auth-password'])
        ->name('verification.verify');

    Route::middleware(['auth:sanctum', 'active.account'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
        Route::post('/auth/email/verification-notification', [AuthController::class, 'sendVerification'])
            ->middleware('throttle:auth-password');
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions/{id}', [AuthController::class, 'revokeSession']);

        Route::get('/meta', MetaController::class)->name('api.v1.meta');

        Route::middleware('verified.email')->group(function (): void {
            Route::get('/profile', [ProfileController::class, 'show']);
            Route::put('/profile', [ProfileController::class, 'update']);
            Route::get('/profile/consents', [ProfileController::class, 'consents']);
            Route::put('/profile/consents', [ProfileController::class, 'updateConsents']);
            Route::get('/profile/devices', [ProfileController::class, 'devices']);
            Route::post('/profile/devices', [ProfileController::class, 'storeDevice']);
            Route::get('/zones', [ProfileController::class, 'zones']);

            Route::get('/tests', [TestSessionController::class, 'index']);
            Route::post('/tests', [TestSessionController::class, 'store'])
                ->middleware('throttle:measurement-session');
            Route::get('/tests/{id}', [TestSessionController::class, 'show']);
            Route::post('/tests/{id}/results', [TestSessionController::class, 'storeResults']);
            Route::get('/tests/{id}/diagnosis', [DiagnosisController::class, 'show']);

            Route::get('/reports', [IsolationController::class, 'reports']);
            Route::get('/reports/{report}', [IsolationController::class, 'showReport']);
            Route::get('/reports/{report}/attachments/{attachment}', [IsolationController::class, 'showAttachment']);
            Route::get('/zones/{zone}/published-incidents', [IsolationController::class, 'publishedIncidents']);

            Route::middleware('permission:users.manage')->group(function (): void {
                Route::get('/admin/users', [AdminUserController::class, 'index']);
                Route::post('/admin/users', [AdminUserController::class, 'store']);
                Route::put('/admin/users/{user}', [AdminUserController::class, 'update']);
            });

            Route::get('/admin/roles', [AdminCatalogController::class, 'roles'])
                ->middleware('permission:roles.read');
            Route::get('/admin/zones', [AdminCatalogController::class, 'zones'])
                ->middleware('permission:zones.manage');
            Route::post('/admin/zones', [AdminCatalogController::class, 'storeZone'])
                ->middleware('permission:zones.manage');
            Route::get('/admin/audit-logs', [AdminCatalogController::class, 'auditLogs'])
                ->middleware('permission:audit.read');
            Route::get('/admin/test-servers', [AdminTestServerController::class, 'index'])
                ->middleware('permission:test_servers.manage');
            Route::post('/admin/test-servers', [AdminTestServerController::class, 'store'])
                ->middleware('permission:test_servers.manage');
            Route::get('/admin/diagnosis-settings', [DiagnosisController::class, 'settings'])
                ->middleware('permission:diagnosis.settings.manage');
            Route::put('/admin/diagnosis-settings', [DiagnosisController::class, 'updateSettings'])
                ->middleware('permission:diagnosis.settings.manage');
        });
    });
});
