<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureVerifiedEmail;
use App\Http\Middleware\ForceJsonResponse;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->statefulApi();
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);
        $middleware->alias([
            'permission' => EnsurePermission::class,
            'verified.email' => EnsureVerifiedEmail::class,
            'active.account' => EnsureActiveAccount::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            // Les clients mobiles Bearer n'utilisent pas le cookie CSRF.
            // Les appels SPA dashboard restent protégés par CSRF.
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson() || $request->is('/'),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'unauthenticated',
                'Authentification requise.',
                401,
            );
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'forbidden',
                'Accès interdit.',
                403,
            );
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'validation_failed',
                'Les données envoyées sont invalides.',
                422,
                $e->errors(),
            );
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson() && ! $request->is('/')) {
                return null;
            }

            return ApiResponse::error(
                'not_found',
                'Cette ressource est introuvable.',
                404,
            );
        });

        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'csrf_mismatch',
                'Jeton CSRF invalide ou expiré.',
                419,
            );
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'rate_limited',
                'Trop de requêtes. Réessayez plus tard.',
                429,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                return null;
            }

            report($e);

            return ApiResponse::error(
                'internal_error',
                'Une erreur interne est survenue.',
                500,
            );
        });
    })->create();
