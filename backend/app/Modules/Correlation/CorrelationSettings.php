<?php

namespace App\Modules\Correlation;

use App\Models\CorrelationSetting;

class CorrelationSettings
{
    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'min_distinct_subscribers' => '10',
            'min_abnormal_ratio' => '0.40',
            'observation_window_minutes' => '15',
            'evaluation_interval_minutes' => '5',
            'persistence_min_observations' => '2',
            'disappearance_missed_evaluations' => '2',
            'rule_collective_measurements_enabled' => '1',
            'rule_collective_reports_enabled' => '1',
            'config_version' => '2026-12-30-c1',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function current(): array
    {
        $stored = CorrelationSetting::query()->pluck('value', 'key')->all();

        return array_merge(self::defaults(), $stored);
    }
}
