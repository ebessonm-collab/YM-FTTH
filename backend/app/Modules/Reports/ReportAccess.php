<?php

namespace App\Modules\Reports;

use App\Models\User;
use App\Models\UserReport;
use App\Support\PermissionCatalog;

class ReportAccess
{
    public function canView(User $user, UserReport $report): bool
    {
        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_SELF) && $report->user_id === $user->id) {
            return true;
        }

        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_ALL)) {
            return true;
        }

        if (! $user->hasPermission(PermissionCatalog::REPORTS_READ_ZONE)) {
            return false;
        }

        $zoneId = $user->profile?->geographic_zone_id;

        return $zoneId !== null
            && $report->zone_assignment === 'affecte'
            && $report->geographic_zone_id === $zoneId;
    }

    public function canQualify(User $user, UserReport $report): bool
    {
        if (! $user->hasPermission(PermissionCatalog::REPORTS_QUALIFY)) {
            return false;
        }

        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_ALL)) {
            return true;
        }

        return $this->canView($user, $report) && $user->hasPermission(PermissionCatalog::REPORTS_READ_ZONE);
    }

    public function canWriteInternal(User $user, UserReport $report): bool
    {
        return $this->canQualify($user, $report);
    }

    public function canAssignZone(User $user): bool
    {
        return $user->hasPermission(PermissionCatalog::REPORTS_READ_ALL);
    }
}
