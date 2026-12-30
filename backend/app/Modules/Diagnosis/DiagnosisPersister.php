<?php

namespace App\Modules\Diagnosis;

use App\Models\DiagnosisFinding;
use App\Models\DiagnosisRun;
use App\Models\Recommendation;
use App\Models\TestSession;
use Illuminate\Support\Facades\DB;

final class DiagnosisPersister
{
    public function store(TestSession $session, DiagnosisResult $result): DiagnosisRun
    {
        return DB::transaction(function () use ($session, $result): DiagnosisRun {
            $existing = DiagnosisRun::query()->where('test_session_id', $session->id)->first();
            if ($existing !== null) {
                $existing->findings()->delete();
                $existing->recommendations()->delete();
                $existing->delete();
            }

            $payload = $result->toArray($session->id);
            $run = DiagnosisRun::query()->create([
                'test_session_id' => $session->id,
                'conclusion_code' => $result->conclusionCode,
                'diagnostic_status' => $result->diagnosticStatus,
                'conclusion_label' => $result->conclusionLabel,
                'confidence' => FixedPoint::fromHundredths($result->confidenceHundredths),
                'engine_version' => $result->engineVersion,
                'ruleset_version' => $result->rulesetVersion,
                'measurement_server_status' => $result->measurementServerStatus,
                'disclaimer' => $result->disclaimer,
                'limitations' => $result->limitations,
                'observed_values' => $result->observedValues,
                'payload' => $payload,
            ]);

            foreach ($result->hypotheses as $hypothesis) {
                DiagnosisFinding::query()->create([
                    'diagnosis_run_id' => $run->id,
                    'code' => $hypothesis['code'],
                    'label' => $hypothesis['label'],
                    'confidence' => $hypothesis['confidence'],
                    'evidence' => $hypothesis['evidence'] ?? [],
                ]);
            }

            foreach ($result->recommendations as $recommendation) {
                Recommendation::query()->create([
                    'diagnosis_run_id' => $run->id,
                    'code' => $recommendation['code'],
                    'body' => $recommendation['body'],
                ]);
            }

            return $run->fresh(['findings', 'recommendations']);
        });
    }
}
