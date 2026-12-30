<?php

namespace Database\Seeders;

use App\Models\CorrelationSetting;
use App\Modules\Correlation\CorrelationSettings;
use Illuminate\Database\Seeder;

class CorrelationSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (CorrelationSettings::defaults() as $key => $value) {
            CorrelationSetting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }
    }
}
