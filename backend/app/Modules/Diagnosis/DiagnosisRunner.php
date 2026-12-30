<?php

namespace App\Modules\Diagnosis;

use App\Models\DiagnosisRun;
use App\Models\TestSession;
use Illuminate\Support\Facades\Log;
use Throwable;

class DiagnosisRunner
{
    public function __construct(
        private readonly DiagnosisInputFactory $inputs,
        private readonly DiagnosisPersister $persister,
    ) {}

    public function runForSession(TestSession $session): ?DiagnosisRun
    {
        try {
            $settings = DiagnosisSettings::fromConfig();
            $engine = new DiagnosisEngine($settings);
            $result = $engine->diagnose($this->inputs->fromSession($session->fresh(['networkMeasurement', 'wifiMeasurement', 'user.profile'])));

            return $this->persister->store($session, $result);
        } catch (Throwable $e) {
            Log::error('diagnosis_failed', [
                'test_session_id' => $session->id,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function runWithoutBlocking(TestSession $session): void
    {
        $this->runForSession($session);
    }
}
