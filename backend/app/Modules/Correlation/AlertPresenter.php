<?php

namespace App\Modules\Correlation;

use App\Models\Alert;
use App\Models\AlertComment;
use App\Models\AlertObservation;

class AlertPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Alert $alert, bool $detail = false): array
    {
        $alert->loadMissing(['zone', 'observations', 'evidence', 'comments', 'events']);
        $latest = $alert->observations->last();

        $payload = [
            'id' => $alert->id,
            'zone_id' => $alert->geographic_zone_id,
            'zone_code' => $alert->zone?->code,
            'alert_type' => $alert->alert_type,
            'rule_code' => $alert->rule_code,
            'status' => $alert->status,
            'episode_state' => $alert->episode_state,
            'observation_state' => $alert->observation_state,
            'sample_size' => $latest?->sample_size,
            'distinct_subscribers' => $alert->distinct_subscribers,
            'abnormal_ratio' => $latest?->abnormal_ratio,
            'config_version' => $alert->config_version,
            'engine_version' => CorrelationEngine::ENGINE_VERSION,
            'window_started_at' => $alert->window_started_at?->utc()->toIso8601String(),
            'last_observed_at' => $alert->last_observed_at?->utc()->toIso8601String(),
            'ended_at' => $alert->ended_at?->utc()->toIso8601String(),
            'is_simulated' => $alert->is_simulated,
            'simulation_label' => $alert->simulation_label,
            'zone_limit' => AlertEpisodeService::ZONE_LIMIT,
            'zone_limit_label' => 'Zone déclarée dans le profil, copiée par le serveur. Ce n\'est pas une position certifiée.',
            'disclaimer' => 'Alerte candidate à qualifier. Ce n\'est pas une confirmation de panne ni une coupure de fibre.',
        ];

        if (! $detail) {
            return $payload;
        }

        $payload['reasons'] = $latest?->payload['reasons'] ?? [];
        $payload['exclusions'] = $latest?->payload['exclusions'] ?? [];
        $payload['source_contribution'] = $latest?->payload['source_contribution'] ?? null;
        $payload['evidence'] = $alert->evidence->map(fn ($item) => [
            'id' => $item->id,
            'evidence_type' => $item->evidence_type,
            'payload' => $item->payload,
        ])->values();
        $payload['observations'] = $alert->observations->map(fn (AlertObservation $observation) => [
            'observed_at' => $observation->observed_at?->utc()->toIso8601String(),
            'sample_size' => $observation->sample_size,
            'distinct_subscribers' => $observation->distinct_subscribers,
            'abnormal_ratio' => $observation->abnormal_ratio,
            'candidate' => (bool) ($observation->payload['candidate'] ?? false),
        ])->values();
        $payload['comments'] = $alert->comments->map(fn (AlertComment $comment) => [
            'id' => $comment->id,
            'body' => $comment->body,
            'created_at' => $comment->created_at?->utc()->toIso8601String(),
        ])->values();
        $payload['events'] = $alert->events->map(fn ($event) => [
            'event_type' => $event->event_type,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'created_at' => $event->created_at?->utc()->toIso8601String(),
        ])->values();

        return $payload;
    }
}
