<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasVerifiedEmail()) {
            return ApiResponse::error(
                'email_unverified',
                'Vérifiez votre adresse e-mail avant de continuer.',
                403,
            );
        }

        return $next($request);
    }
}
