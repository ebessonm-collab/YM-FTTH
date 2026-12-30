<?php

namespace App\Modules\Correlation;

use App\Models\GeographicZone;
use App\Models\TestSession;
use App\Models\UserReport;

class ZoneTrust
{
    /** @var array<string, bool> */
    private array $zoneExists = [];

    public function sessionIsReliable(TestSession $session, string $zoneId): bool
    {
        if ($session->geographic_zone_id !== $zoneId) {
            return false;
        }

        if ($session->zone_source !== 'profile') {
            return false;
        }

        return $this->zoneExists($zoneId);
    }

    public function reportIsReliable(UserReport $report, string $zoneId): bool
    {
        if ($report->zone_assignment !== 'affecte' || $report->geographic_zone_id !== $zoneId) {
            return false;
        }

        if (! $this->zoneExists($zoneId)) {
            return false;
        }

        if ($this->hasOperatorAssignment($report)) {
            return true;
        }

        $session = $report->session;
        if ($session !== null) {
            return $this->sessionIsReliable($session, $zoneId);
        }

        $profileZone = $report->user?->profile?->geographic_zone_id;

        return is_string($profileZone) && $profileZone === $zoneId;
    }

    public function hasOperatorAssignment(UserReport $report): bool
    {
        $events = $report->relationLoaded('events')
            ? $report->events
            : $report->events()->get();

        return $events->contains(fn ($event) => $event->event_type === 'zone_assigned');
    }

    private function zoneExists(string $zoneId): bool
    {
        return $this->zoneExists[$zoneId] ??= GeographicZone::query()->whereKey($zoneId)->exists();
    }
}
