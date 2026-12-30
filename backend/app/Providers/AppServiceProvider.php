<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('health', function (Request $request) {
            $perMinute = max(1, (int) config('moov.health_rate_limit_per_minute', 30));

            return Limit::perMinute($perMinute)->by($request->ip() ?: 'unknown');
        });
    }
}
