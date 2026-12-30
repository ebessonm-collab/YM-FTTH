<?php

namespace App\Policies;

use App\Models\Alert;
use App\Models\User;
use App\Support\PermissionCatalog;

class AlertPolicy
{
    public function view(User $user, Alert $alert): bool
    {
        if ($user->hasPermission(PermissionCatalog::ALERTS_READ_ALL)) {
            return true;
        }

        if (! $user->hasPermission(PermissionCatalog::ALERTS_READ) && ! $user->hasPermission(PermissionCatalog::ALERTS_READ_ZONE)) {
            return false;
        }

        $zoneId = $user->profile?->geographic_zone_id;

        return $zoneId !== null
            && $alert->geographic_zone_id !== null
            && $alert->geographic_zone_id === $zoneId;
    }

    public function qualify(User $user, Alert $alert): bool
    {
        if (! $user->hasPermission(PermissionCatalog::ALERTS_CONFIRM) && ! $user->hasPermission(PermissionCatalog::ALERTS_REJECT)) {
            return false;
        }

        return $this->view($user, $alert);
    }

    public function confirm(User $user, Alert $alert): bool
    {
        return $user->hasPermission(PermissionCatalog::ALERTS_CONFIRM) && $this->view($user, $alert);
    }

    public function reject(User $user, Alert $alert): bool
    {
        return $user->hasPermission(PermissionCatalog::ALERTS_REJECT) && $this->view($user, $alert);
    }
}
