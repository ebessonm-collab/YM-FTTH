<?php

namespace App\Support;

use App\Modules\Correlation\CorrelationSettings;
use Illuminate\Console\Scheduling\Schedule;

class CorrelationScheduler
{
    public static function register(?Schedule $schedule = null): void
    {
        if (! (bool) config('correlation.scheduler_enabled')) {
            return;
        }

        $schedule ??= app(Schedule::class);

        $schedule->command('correlation:evaluate')
            ->everyMinute()
            ->when(function (): bool {
                $interval = max(1, (int) (CorrelationSettings::current()['evaluation_interval_minutes'] ?? 5));

                return ((int) now('UTC')->format('i')) % $interval === 0;
            })
            ->withoutOverlapping();
    }
}
