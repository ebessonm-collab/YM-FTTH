<?php

namespace App\Modules\Reports;

use App\Models\GeographicZone;
use App\Models\TestSession;
use App\Models\User;

class ZoneResolver
{
    /**
     * @return array{zone_id: ?string, assignment: string}
     */
    public function resolve(User $user, ?TestSession $session): array
    {
        $sessionZone = $this->existingZoneId($session?->geographic_zone_id);
        if ($sessionZone !== null) {
            return ['zone_id' => $sessionZone, 'assignment' => 'affecte'];
        }

        $user->loadMissing('profile');
        $profileZone = $this->existingZoneId($user->profile?->geographic_zone_id);
        if ($profileZone !== null) {
            return ['zone_id' => $profileZone, 'assignment' => 'affecte'];
        }

        return ['zone_id' => null, 'assignment' => 'non_affecte'];
    }

    public function existingZoneId(?string $zoneId): ?string
    {
        if ($zoneId === null || $zoneId === '') {
            return null;
        }

        return GeographicZone::query()->whereKey($zoneId)->exists() ? $zoneId : null;
    }
}
