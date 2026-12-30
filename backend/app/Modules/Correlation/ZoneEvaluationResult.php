<?php

namespace App\Modules\Correlation;

final class ZoneEvaluationResult
{
    /**
     * @param  list<string>  $reasons
     * @param  array<string, int>  $exclusions
     */
    public function __construct(
        public readonly string $zoneId,
        public readonly string $evaluatedAt,
        public readonly string $windowStartedAt,
        public readonly string $windowEndedAt,
        public readonly string $configVersion,
        public readonly int $sampleSize,
        public readonly int $distinctSubscribers,
        public readonly ?float $abnormalRatio,
        public readonly int $technicalSignalCount,
        public readonly int $reportSignalCount,
        public readonly int $technicalAbnormalSubscribers,
        public readonly int $reportAbnormalSubscribers,
        public readonly string $sourceContribution,
        public readonly bool $minSubscribersMet,
        public readonly bool $minRatioMet,
        public readonly bool $thresholdsMet,
        public readonly bool $candidate,
        public readonly array $reasons,
        public readonly array $exclusions,
        public readonly bool $isSimulated,
        public readonly ?string $simulationLabel,
        public readonly bool $mixedData,
        public readonly int $minDistinctSubscribers,
        public readonly float $minAbnormalRatio,
        public readonly int $observationWindowMinutes,
        public readonly bool $insufficientAfterFilter = false,
        public readonly bool $perimeterSimulated = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'zone_id' => $this->zoneId,
            'evaluated_at' => $this->evaluatedAt,
            'window_started_at' => $this->windowStartedAt,
            'window_ended_at' => $this->windowEndedAt,
            'config_version' => $this->configVersion,
            'sample_size' => $this->sampleSize,
            'distinct_subscribers' => $this->distinctSubscribers,
            'abnormal_ratio' => $this->abnormalRatio,
            'technical_signal_count' => $this->technicalSignalCount,
            'report_signal_count' => $this->reportSignalCount,
            'technical_abnormal_subscribers' => $this->technicalAbnormalSubscribers,
            'report_abnormal_subscribers' => $this->reportAbnormalSubscribers,
            'source_contribution' => $this->sourceContribution,
            'min_subscribers_met' => $this->minSubscribersMet,
            'min_ratio_met' => $this->minRatioMet,
            'thresholds_met' => $this->thresholdsMet,
            'candidate' => $this->candidate,
            'reasons' => $this->reasons,
            'exclusions' => $this->exclusions,
            'is_simulated' => $this->isSimulated,
            'simulation_label' => $this->simulationLabel,
            'mixed_data' => $this->mixedData,
            'insufficient_after_filter' => $this->insufficientAfterFilter,
            'perimeter_simulated' => $this->perimeterSimulated,
            'min_distinct_subscribers' => $this->minDistinctSubscribers,
            'min_abnormal_ratio' => $this->minAbnormalRatio,
            'observation_window_minutes' => $this->observationWindowMinutes,
        ];
    }
}
