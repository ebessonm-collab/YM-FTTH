<?php

use App\Http\Controllers\Api\V1\AdminCatalogController;
use App\Http\Controllers\Api\V1\AdminTestServerController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DiagnosisController;
use App\Http\Controllers\Api\V1\FeedbackController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IsolationController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OperatorAlertController;
use App\Http\Controllers\Api\V1\OperatorIncidentController;
use App\Http\Controllers\Api\V1\OperatorReportController;
use App\Http\Controllers\Api\V1\OperatorTestController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReportController;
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
            Route::post('/tests/{id}/feedback', [FeedbackController::class, 'store']);
            Route::get('/tests/{id}/feedback', [FeedbackController::class, 'show']);

            Route::get('/reports', [ReportController::class, 'index']);
            Route::post('/reports', [ReportController::class, 'store'])
                ->middleware('throttle:reports-create');
            Route::get('/reports/{report}', [ReportController::class, 'show']);
            Route::post('/reports/{report}/comments', [ReportController::class, 'comment'])
                ->middleware('throttle:reports-comment');
            Route::post('/reports/{report}/attachments', [ReportController::class, 'storeAttachment']);
            Route::get('/reports/{report}/attachments/{attachment}', [ReportController::class, 'downloadAttachment']);
            Route::post('/reports/{report}/reopen', [ReportController::class, 'reopen']);

            Route::get('/operator/reports', [OperatorReportController::class, 'index']);
            Route::patch('/operator/reports/{report}', [OperatorReportController::class, 'update']);
            Route::post('/operator/reports/{report}/assign-zone', [OperatorReportController::class, 'assignZone']);
            Route::get('/operator/tests', [OperatorTestController::class, 'index']);
            Route::get('/operator/alerts', [OperatorAlertController::class, 'index']);
            Route::get('/operator/alerts/{alert}', [OperatorAlertController::class, 'show']);
            Route::post('/operator/alerts/{alert}/confirm', [OperatorAlertController::class, 'confirm']);
            Route::post('/operator/alerts/{alert}/reject', [OperatorAlertController::class, 'reject']);
            Route::post('/operator/alerts/{alert}/to-incident', [OperatorIncidentController::class, 'transform']);
            Route::get('/operator/incidents', [OperatorIncidentController::class, 'index']);
            Route::post('/operator/incidents', [OperatorIncidentController::class, 'store']);
            Route::get('/operator/incidents/{incident}', [OperatorIncidentController::class, 'show']);
            Route::post('/operator/incidents/{incident}/assign', [OperatorIncidentController::class, 'assign']);
            Route::post('/operator/incidents/{incident}/comments', [OperatorIncidentController::class, 'comment']);
            Route::post('/operator/incidents/{incident}/transition', [OperatorIncidentController::class, 'transition']);
            Route::post('/operator/incidents/{incident}/publish', [OperatorIncidentController::class, 'publish']);
            Route::post('/operator/incidents/{incident}/unpublish', [OperatorIncidentController::class, 'unpublish']);
            Route::post('/operator/incidents/{incident}/reports', [OperatorIncidentController::class, 'linkReport']);

            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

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
