<?php

namespace Database\Seeders;

use App\Models\DiagnosisSetting;
use App\Modules\Diagnosis\DiagnosisSettings;
use Illuminate\Database\Seeder;

class DiagnosisSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DiagnosisSettings::defaults()->toArray() as $key => $value) {
            DiagnosisSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) $value],
            );
        }
    }
}
