<?php

namespace App\Modules\Correlation;

use App\Models\Alert;
use App\Models\AlertEvent;
use App\Models\AlertEvidence;
use App\Models\AlertObservation;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AlertEpisodeService
{
    public const ALERT_TYPE = 'degradation_collective';

    public const RULE_CODE = 'acces_collectif';

    public const ZONE_LIMIT = 'zone_declaree_profil';

    public const SOURCE_CHANGED = 'source_changed';

    public function applyWindow(ZoneWindowEvaluation $window): void
    {
        $evaluatedAt = CarbonImmutable::parse($window->real->evaluatedAt)->utc();

        DB::transaction(function () use ($window, $evaluatedAt) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$window->real->zoneId.'|'.self::RULE_CODE]);

            $this->applyPerimeter($window->real, $window->simulated, $evaluatedAt);
            $this->applyPerimeter($window->simulated, $window->real, $evaluatedAt);
        });
    }

    public function apply(ZoneEvaluationResult $result): ?Alert
    {
        $evaluatedAt = CarbonImmutable::parse($result->evaluatedAt)->utc();

        return DB::transaction(function () use ($result, $evaluatedAt) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$result->zoneId.'|'.self::RULE_CODE]);

            return $this->applyPerimeter($result, null, $evaluatedAt);
        });
    }

    private function applyPerimeter(ZoneEvaluationResult $result, ?ZoneEvaluationResult $opposite, CarbonImmutable $evaluatedAt): ?Alert
    {
        $active = $this->lockActiveEpisode($result->zoneId, $result->perimeterSimulated);

        if ($active !== null && $this->alreadyObserved($active, $evaluatedAt)) {
            return $active->fresh(['observations', 'evidence', 'events']);
        }

        if ($active !== null && $this->sourceChanged($active, $result, $opposite)) {
            return $this->closeForSourceChange($active, $opposite ?? $result, $evaluatedAt);
        }

        if ($result->insufficientAfterFilter) {
            return $active?->fresh(['observations', 'evidence', 'events']);
        }

        if ($result->candidate) {
            return $active === null
                ? $this->openEpisode($result, $evaluatedAt)
                : $this->refreshEpisode($active, $result, $evaluatedAt);
        }

        if ($active === null) {
            return null;
        }

        return $this->registerMiss($active, $result, $evaluatedAt);
    }

    private function lockActiveEpisode(string $zoneId, bool $simulated): ?Alert
    {
        return Alert::query()
            ->where('geographic_zone_id', $zoneId)
            ->where('alert_type', self::ALERT_TYPE)
            ->where('rule_code', self::RULE_CODE)
            ->where('is_simulated', $simulated)
            ->where('episode_state', 'active')
            ->whereNull('ended_at')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Décision 1 : la nature de l'épisode n'a plus aucune donnée admissible,
     * et l'autre nature est admissible. Ce n'est pas une fenêtre mixte où
     * l'épisode conserve encore des données de sa propre nature.
     */
    private function sourceChanged(Alert $alert, ZoneEvaluationResult $result, ?ZoneEvaluationResult $opposite): bool
    {
        if ($opposite === null) {
            return false;
        }

        if ($result->sampleSize > 0) {
            return false;
        }

        return $opposite->sampleSize > 0;
    }

    private function alreadyObserved(Alert $alert, CarbonImmutable $evaluatedAt): bool
    {
        return AlertObservation::query()
            ->where('alert_id', $alert->id)
            ->where('observed_at', $evaluatedAt)
            ->exists();
    }

    private function openEpisode(ZoneEvaluationResult $result, CarbonImmutable $evaluatedAt): Alert
    {
        try {
            $alert = Alert::query()->create([
                'geographic_zone_id' => $result->zoneId,
                'alert_type' => self::ALERT_TYPE,
                'rule_code' => self::RULE_CODE,
                'config_version' => $result->configVersion,
                'status' => 'a_qualifier',
                'episode_state' => 'active',
                'observation_state' => 'nouvelle',
                'priority' => 'normale',
                'confidence' => $result->abnormalRatio,
                'distinct_subscribers' => $result->distinctSubscribers,
                'source' => 'correlation',
                'is_simulated' => $result->perimeterSimulated,
                'simulation_label' => $result->perimeterSimulated ? Alert::SIMULATION_NOTICE : null,
                'window_started_at' => $result->windowStartedAt,
                'last_observed_at' => $evaluatedAt,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $existing = $this->lockActiveEpisode($result->zoneId, $result->perimeterSimulated) ?? Alert::query()
                ->where('geographic_zone_id', $result->zoneId)
                ->where('alert_type', self::ALERT_TYPE)
                ->where('rule_code', self::RULE_CODE)
                ->where('is_simulated', $result->perimeterSimulated)
                ->where('episode_state', 'active')
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->alreadyObserved($existing, $evaluatedAt)) {
                return $existing;
            }

            if ($result->insufficientAfterFilter) {
                return $existing;
            }

            return $result->candidate
                ? $this->refreshEpisode($existing, $result, $evaluatedAt)
                : $this->registerMiss($existing, $result, $evaluatedAt);
        }

        $this->recordObservation($alert, $result, $evaluatedAt, true);
        $this->recordEvidence($alert, $result);
        $this->recordEvent($alert, 'episode_opened', null, 'a_qualifier', [
            'observation_state' => 'nouvelle',
            'zone_limit' => self::ZONE_LIMIT,
        ]);
        AuditLogger::record('alert.episode_opened', null, Alert::class, $alert->id, [
            'zone_id' => $result->zoneId,
            'status' => 'a_qualifier',
            'zone_limit' => self::ZONE_LIMIT,
        ]);

        return $alert->fresh(['observations', 'evidence', 'events']);
    }

    private function refreshEpisode(Alert $alert, ZoneEvaluationResult $result, CarbonImmutable $evaluatedAt): Alert
    {
        $this->recordObservation($alert, $result, $evaluatedAt, true);
        $consecutiveCandidates = $this->trailingStreak($alert, true);
        $persistence = (int) CorrelationSettings::current()['persistence_min_observations'];
        $observationState = $consecutiveCandidates >= $persistence ? 'persistante' : 'nouvelle';
        $previous = $alert->observation_state;

        $alert->forceFill([
            'observation_state' => $observationState,
            'distinct_subscribers' => $result->distinctSubscribers,
            'confidence' => $result->abnormalRatio,
            'config_version' => $result->configVersion,
            'window_started_at' => $result->windowStartedAt,
            'last_observed_at' => $evaluatedAt,
        ])->save();

        $this->recordEvidence($alert, $result);

        if ($previous !== $observationState) {
            $this->recordEvent($alert, 'episode_persisted', $alert->status, $alert->status, [
                'observation_state' => $observationState,
            ]);
            AuditLogger::record('alert.episode_persisted', null, Alert::class, $alert->id, [
                'observation_state' => $observationState,
            ]);
        }

        return $alert->fresh(['observations', 'evidence', 'events']);
    }

    private function closeForSourceChange(Alert $alert, ZoneEvaluationResult $result, CarbonImmutable $evaluatedAt): Alert
    {
        $status = $alert->status;
        $previousSimulated = (bool) $alert->is_simulated;

        $alert->forceFill([
            'episode_state' => 'ended',
            'observation_state' => self::SOURCE_CHANGED,
            'ended_at' => $evaluatedAt,
        ])->save();

        $this->recordEvent($alert, 'episode_ended', $status, $status, [
            'reason' => self::SOURCE_CHANGED,
            'observation_state' => self::SOURCE_CHANGED,
            'previous_is_simulated' => $previousSimulated,
            'incoming_is_simulated' => $result->isSimulated,
            'incoming_mixed_data' => $result->mixedData,
        ]);
        AuditLogger::record('alert.episode_ended', null, Alert::class, $alert->id, [
            'reason' => self::SOURCE_CHANGED,
            'observation_state' => self::SOURCE_CHANGED,
            'status' => $status,
        ]);

        return $alert->fresh(['observations', 'evidence', 'events']);
    }

    private function registerMiss(Alert $alert, ZoneEvaluationResult $result, CarbonImmutable $evaluatedAt): Alert
    {
        $this->recordObservation($alert, $result, $evaluatedAt, false);
        $misses = $this->trailingStreak($alert, false);
        $needed = (int) CorrelationSettings::current()['disappearance_missed_evaluations'];

        $alert->forceFill([
            'last_observed_at' => $evaluatedAt,
            'window_started_at' => $result->windowStartedAt,
        ])->save();

        if ($misses >= $needed) {
            $alert->forceFill([
                'episode_state' => 'ended',
                'observation_state' => 'disparue',
                'ended_at' => $evaluatedAt,
            ])->save();
            $this->recordEvent($alert, 'episode_ended', $alert->status, $alert->status, [
                'observation_state' => 'disparue',
                'missed_evaluations' => $misses,
            ]);
            AuditLogger::record('alert.episode_ended', null, Alert::class, $alert->id, [
                'observation_state' => 'disparue',
            ]);
        }

        return $alert->fresh(['observations', 'evidence', 'events']);
    }

    private function trailingStreak(Alert $alert, bool $candidate): int
    {
        $observations = AlertObservation::query()
            ->where('alert_id', $alert->id)
            ->orderByDesc('observed_at')
            ->get();

        $count = 0;
        foreach ($observations as $observation) {
            $isCandidate = ($observation->payload['candidate'] ?? false) === true;
            if ($isCandidate !== $candidate) {
                break;
            }
            $count++;
        }

        return $count;
    }

    private function recordObservation(Alert $alert, ZoneEvaluationResult $result, CarbonImmutable $evaluatedAt, bool $candidate): void
    {
        AlertObservation::query()->create([
            'alert_id' => $alert->id,
            'observed_at' => $evaluatedAt,
            'distinct_subscribers' => $result->distinctSubscribers,
            'sample_size' => $result->sampleSize,
            'abnormal_ratio' => $result->abnormalRatio,
            'payload' => [
                'candidate' => $candidate,
                'reasons' => $result->reasons,
                'exclusions' => $result->exclusions,
                'source_contribution' => $result->sourceContribution,
                'config_version' => $result->configVersion,
                'engine_version' => CorrelationEngine::ENGINE_VERSION,
                'window_started_at' => $result->windowStartedAt,
                'window_ended_at' => $result->windowEndedAt,
                'zone_limit' => self::ZONE_LIMIT,
                'mixed_data' => $result->mixedData,
                'is_simulated' => $result->perimeterSimulated,
            ],
        ]);
    }

    private function recordEvidence(Alert $alert, ZoneEvaluationResult $result): void
    {
        AlertEvidence::query()->create([
            'alert_id' => $alert->id,
            'evidence_type' => 'agregat_zone',
            'payload' => [
                'sample_size' => $result->sampleSize,
                'distinct_subscribers' => $result->distinctSubscribers,
                'abnormal_ratio' => $result->abnormalRatio,
                'technical_signal_count' => $result->technicalSignalCount,
                'report_signal_count' => $result->reportSignalCount,
                'source_contribution' => $result->sourceContribution,
                'reasons' => array_values(array_unique([...$result->reasons, self::ZONE_LIMIT])),
                'config_version' => $result->configVersion,
                'engine_version' => CorrelationEngine::ENGINE_VERSION,
                'window_started_at' => $result->windowStartedAt,
                'window_ended_at' => $result->windowEndedAt,
                'zone_limit' => self::ZONE_LIMIT,
                'zone_limit_label' => 'Zone déclarée dans le profil, copiée par le serveur. Ce n\'est pas une position certifiée.',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(Alert $alert, string $type, ?string $from, ?string $to, array $payload = [], ?int $actorId = null): void
    {
        AlertEvent::query()->create([
            'alert_id' => $alert->id,
            'actor_user_id' => $actorId,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505';
    }
}
