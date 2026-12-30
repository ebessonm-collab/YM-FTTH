<?php

namespace App\Providers;

use App\Models\Alert;
use App\Models\Incident;
use App\Models\UserReport;
use App\Policies\AlertPolicy;
use App\Policies\IncidentPolicy;
use App\Policies\UserReportPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Gate::policy(UserReport::class, UserReportPolicy::class);
        Gate::policy(Incident::class, IncidentPolicy::class);
        Gate::policy(Alert::class, AlertPolicy::class);

        RateLimiter::for('health', function (Request $request) {
            $perMinute = max(1, (int) config('moov.health_rate_limit_per_minute', 30));

            return Limit::perMinute($perMinute)->by($request->ip() ?: 'unknown');
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute((int) config('moov.auth_login_rate_limit_per_minute', 5))
                ->by($email.'|'.$request->ip());
        });

        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute((int) config('moov.auth_register_rate_limit_per_minute', 5))
                ->by($request->ip() ?: 'unknown');
        });

        RateLimiter::for('auth-password', function (Request $request) {
            return Limit::perMinute((int) config('moov.auth_password_rate_limit_per_minute', 3))
                ->by($request->ip() ?: 'unknown');
        });

        RateLimiter::for('measurement-session', function (Request $request) {
            $userId = $request->user()?->id ?: 'anon';

            return Limit::perMinute((int) config('moov.measurement_session_rate_limit_per_minute', 6))
                ->by($userId.'|'.$request->ip());
        });

        RateLimiter::for('reports-create', function (Request $request) {
            $userId = $request->user()?->id ?: 'anon';

            return Limit::perHour((int) config('moov.reports_create_rate_limit_per_hour', 5))
                ->by('reports-create|'.$userId);
        });

        RateLimiter::for('reports-comment', function (Request $request) {
            $userId = $request->user()?->id ?: 'anon';

            return Limit::perHour((int) config('moov.reports_comment_rate_limit_per_hour', 20))
                ->by('reports-comment|'.$userId);
        });
    }
}
