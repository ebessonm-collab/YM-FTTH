<?php

namespace App\Modules\Diagnosis;

final class DiagnosisResult
{
    /**
     * @param  list<array<string, mixed>>  $hypotheses
     * @param  list<array<string, mixed>>  $limitations
     * @param  array<string, mixed>  $observedValues
     * @param  list<array<string, mixed>>  $recommendations
     */
    public function __construct(
        public readonly string $diagnosticStatus,
        public readonly string $conclusionCode,
        public readonly string $conclusionLabel,
        public readonly int $confidenceHundredths,
        public readonly string $engineVersion,
        public readonly string $rulesetVersion,
        public readonly string $measurementServerStatus,
        public readonly array $hypotheses,
        public readonly array $limitations,
        public readonly array $observedValues,
        public readonly array $recommendations,
        public readonly string $disclaimer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(?string $testSessionId = null): array
    {
        $payload = [
            'diagnostic_status' => $this->diagnosticStatus,
            'conclusion_code' => $this->conclusionCode,
            'conclusion_label' => $this->conclusionLabel,
            'confidence' => FixedPoint::asJsonNumber($this->confidenceHundredths),
            'engine_version' => $this->engineVersion,
            'ruleset_version' => $this->rulesetVersion,
            'packet_loss_available' => false,
            'packet_loss_label' => 'non disponible',
            'measurement_server_status' => $this->measurementServerStatus,
            'hypotheses' => $this->hypotheses,
            'limitations' => $this->limitations,
            'observed_values' => $this->observedValues,
            'recommendations' => $this->recommendations,
            'disclaimer' => $this->disclaimer,
        ];

        if ($testSessionId !== null) {
            $payload = ['test_session_id' => $testSessionId] + $payload;
        }

        return $payload;
    }
}
