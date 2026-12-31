<?php

namespace App\Modules\Incidents;

use App\Models\Incident;

class IncidentPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Incident $incident, bool $detail = false): array
    {
        $incident->loadMissing(['zone', 'comments', 'events', 'reports']);

        $payload = [
            'id' => $incident->id,
            'zone_id' => $incident->geographic_zone_id,
            'zone_code' => $incident->zone?->code,
            'title' => $incident->title,
            'summary' => $incident->summary,
            'status' => $incident->status,
            'origin' => $incident->origin,
            'source_alert_id' => $incident->source_alert_id,
            'is_published' => $incident->is_published,
            'published_at' => $incident->published_at?->utc()->toIso8601String(),
            'is_simulated' => $incident->is_simulated,
            'simulation_label' => $incident->is_simulated ? Incident::SIMULATION_NOTICE : null,
            'assigned_to' => $incident->assigned_to,
            'disclaimer' => 'Incident suivi par l\'équipe. Ce n\'est pas une confirmation de panne ni une coupure de fibre.',
        ];

        if (! $detail) {
            return $payload;
        }

        $payload['comments'] = $incident->comments->map(fn ($comment) => [
            'id' => $comment->id,
            'body' => $comment->body,
            'created_at' => $comment->created_at?->utc()->toIso8601String(),
        ])->values();
        $payload['events'] = $incident->events->map(fn ($event) => [
            'event_type' => $event->event_type,
            'created_at' => $event->created_at?->utc()->toIso8601String(),
        ])->values();
        $payload['report_ids'] = $incident->reports->pluck('id')->values();

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentPublished(Incident $incident): array
    {
        return [
            'id' => $incident->id,
            'title' => $incident->title,
            'status' => $incident->status,
            'zone_id' => $incident->geographic_zone_id,
            'published_at' => $incident->published_at?->utc()->toIso8601String(),
            'is_simulated' => $incident->is_simulated,
            'simulation_label' => $incident->is_simulated ? Incident::SIMULATION_NOTICE : null,
        ];
    }
}
