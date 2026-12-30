<?php

namespace App\Policies;

use App\Models\Incident;
use App\Models\User;
use App\Support\PermissionCatalog;

class IncidentPolicy
{
    public function viewPublished(User $user, Incident $incident): bool
    {
        if (! $incident->is_published) {
            return $user->hasPermission(PermissionCatalog::INCIDENTS_READ);
        }

        if ($user->hasPermission(PermissionCatalog::INCIDENTS_READ)) {
            return true;
        }

        if (! $user->hasPermission(PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE)) {
            return false;
        }

        $zoneId = $user->profile?->geographic_zone_id;

        return $zoneId !== null && $incident->geographic_zone_id === $zoneId;
    }
}
