<?php

use App\Modules\Correlation\CorrelationSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('correlation:evaluate')
    ->everyMinute()
    ->when(function (): bool {
        $interval = max(1, (int) (CorrelationSettings::current()['evaluation_interval_minutes'] ?? 5));

        return ((int) now('UTC')->format('i')) % $interval === 0;
    })
    ->withoutOverlapping();
