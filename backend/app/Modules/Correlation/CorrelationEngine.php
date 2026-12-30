<?php

namespace App\Modules\Correlation;

use App\Models\Alert;
use App\Models\GeographicZone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class CorrelationEngine
{
    public const ENGINE_VERSION = '6.0.0';

    public function __construct(
        private readonly EligibleDataCollector $collector,
        private readonly SignalQualifier $qualifier,
        private readonly SubscriberAggregator $aggregator,
    ) {}

    public function evaluate(string $zoneId, ?CarbonInterface $evaluatedAt = null): ZoneEvaluationResult
    {
        $settings = CorrelationSettings::current();
        $evaluated = CarbonImmutable::parse($evaluatedAt ?? now())->utc();
        $windowMinutes = (int) $settings['observation_window_minutes'];
        $windowStart = $evaluated->subMinutes($windowMinutes);
        $minSubscribers = (int) $settings['min_distinct_subscribers'];
        $minRatio = (float) $settings['min_abnormal_ratio'];
        $measurementsEnabled = ($settings['rule_collective_measurements_enabled'] ?? '1') === '1';
        $reportsEnabled = ($settings['rule_collective_reports_enabled'] ?? '1') === '1';

        $exclusions = [];
        $technicalSignals = [];
        $reportSignals = [];

        $zoneExists = GeographicZone::query()->whereKey($zoneId)->exists();
        if (! $zoneExists) {
            return $this->emptyResult(
                $zoneId,
                $evaluated,
                $windowStart,
                $settings,
                $minSubscribers,
                $minRatio,
                $windowMinutes,
                ['zone_inconnue', 'absence_de_donnees'],
            );
        }

        foreach ($this->collector->sessions($zoneId, $windowStart, $evaluated) as $session) {
            $qualified = $this->qualifier->qualifySession($session, $zoneId, $measurementsEnabled);
            if (! $qualified['admissible']) {
                $this->countExclusion($exclusions, (string) $qualified['reason']);

                continue;
            }
            $technicalSignals[] = [
                'user_id' => (int) $session->user_id,
                'abnormal' => $qualified['abnormal'],
                'simulated' => $qualified['simulated'],
            ];
        }

        foreach ($this->collector->reports($zoneId, $windowStart, $evaluated) as $report) {
            $qualified = $this->qualifier->qualifyReport($report, $zoneId, $reportsEnabled);
            if (! $qualified['admissible']) {
                $this->countExclusion($exclusions, (string) $qualified['reason']);

                continue;
            }
            $reportSignals[] = [
                'user_id' => (int) $report->user_id,
                'abnormal' => $qualified['abnormal'],
                'simulated' => $qualified['simulated'],
            ];
        }

        $buckets = $this->aggregator->aggregate($technicalSignals, $reportSignals);
        $sampleSize = 0;
        $abnormalSubscribers = 0;
        $technicalSignalCount = 0;
        $reportSignalCount = 0;
        $technicalAbnormalSubscribers = 0;
        $reportAbnormalSubscribers = 0;
        $hasSimulated = false;
        $hasReal = false;

        foreach ($buckets as $bucket) {
            if (! $bucket->admissible) {
                continue;
            }
            $sampleSize++;
            $technicalSignalCount += $bucket->technicalSignalCount;
            $reportSignalCount += $bucket->reportSignalCount;
            if ($bucket->abnormal) {
                $abnormalSubscribers++;
            }
            if ($bucket->technicalAbnormal) {
                $technicalAbnormalSubscribers++;
            }
            if ($bucket->reportAbnormal) {
                $reportAbnormalSubscribers++;
            }
            $hasSimulated = $hasSimulated || $bucket->hasSimulated;
            $hasReal = $hasReal || $bucket->hasReal;
        }

        $ratio = $sampleSize > 0 ? round($abnormalSubscribers / $sampleSize, 4) : null;
        $minSubscribersMet = $sampleSize >= $minSubscribers;
        $minRatioMet = $ratio !== null && ($abnormalSubscribers / $sampleSize) + 1e-12 >= $minRatio;
        $mixed = $hasSimulated && $hasReal;
        $thresholdsMet = $minSubscribersMet && $minRatioMet;
        $reasons = [];

        if ($sampleSize === 0) {
            $reasons[] = 'absence_de_donnees';
        }
        if (! $minSubscribersMet) {
            $reasons[] = 'seuil_abonnes_non_atteint';
        }
        if ($sampleSize > 0 && ! $minRatioMet) {
            $reasons[] = 'seuil_ratio_non_atteint';
        }
        if ($mixed) {
            $reasons[] = 'donnees_mixtes_non_melangees';
        }
        if ($thresholdsMet && ! $mixed) {
            $reasons[] = 'seuils_atteints';
        }

        $source = 'aucune';
        if ($technicalAbnormalSubscribers > 0 && $reportAbnormalSubscribers > 0) {
            $source = 'mesures_et_signalements';
        } elseif ($technicalAbnormalSubscribers > 0) {
            $source = 'mesures';
        } elseif ($reportAbnormalSubscribers > 0) {
            $source = 'signalements';
        }

        $simulated = $hasSimulated && ! $hasReal;

        return new ZoneEvaluationResult(
            zoneId: $zoneId,
            evaluatedAt: $evaluated->toIso8601String(),
            windowStartedAt: $windowStart->toIso8601String(),
            windowEndedAt: $evaluated->toIso8601String(),
            configVersion: (string) $settings['config_version'],
            sampleSize: $sampleSize,
            distinctSubscribers: $abnormalSubscribers,
            abnormalRatio: $ratio,
            technicalSignalCount: $technicalSignalCount,
            reportSignalCount: $reportSignalCount,
            technicalAbnormalSubscribers: $technicalAbnormalSubscribers,
            reportAbnormalSubscribers: $reportAbnormalSubscribers,
            sourceContribution: $source,
            minSubscribersMet: $minSubscribersMet,
            minRatioMet: $minRatioMet,
            thresholdsMet: $thresholdsMet,
            candidate: $thresholdsMet && ! $mixed,
            reasons: $reasons,
            exclusions: $exclusions,
            isSimulated: $simulated,
            simulationLabel: $simulated ? Alert::SIMULATION_NOTICE : null,
            mixedData: $mixed,
            minDistinctSubscribers: $minSubscribers,
            minAbnormalRatio: $minRatio,
            observationWindowMinutes: $windowMinutes,
        );
    }

    /**
     * @param  array<string, int>  $exclusions
     */
    private function countExclusion(array &$exclusions, string $reason): void
    {
        $exclusions[$reason] = ($exclusions[$reason] ?? 0) + 1;
        ksort($exclusions);
    }

    /**
     * @param  array<string, string>  $settings
     * @param  list<string>  $reasons
     */
    private function emptyResult(
        string $zoneId,
        CarbonImmutable $evaluated,
        CarbonImmutable $windowStart,
        array $settings,
        int $minSubscribers,
        float $minRatio,
        int $windowMinutes,
        array $reasons,
    ): ZoneEvaluationResult {
        return new ZoneEvaluationResult(
            zoneId: $zoneId,
            evaluatedAt: $evaluated->toIso8601String(),
            windowStartedAt: $windowStart->toIso8601String(),
            windowEndedAt: $evaluated->toIso8601String(),
            configVersion: (string) $settings['config_version'],
            sampleSize: 0,
            distinctSubscribers: 0,
            abnormalRatio: null,
            technicalSignalCount: 0,
            reportSignalCount: 0,
            technicalAbnormalSubscribers: 0,
            reportAbnormalSubscribers: 0,
            sourceContribution: 'aucune',
            minSubscribersMet: false,
            minRatioMet: false,
            thresholdsMet: false,
            candidate: false,
            reasons: $reasons,
            exclusions: [],
            isSimulated: false,
            simulationLabel: null,
            mixedData: false,
            minDistinctSubscribers: $minSubscribers,
            minAbnormalRatio: $minRatio,
            observationWindowMinutes: $windowMinutes,
        );
    }
}
