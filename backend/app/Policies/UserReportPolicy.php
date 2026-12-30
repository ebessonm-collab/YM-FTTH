<?php

namespace App\Policies;

use App\Models\ReportAttachment;
use App\Models\ReportComment;
use App\Models\User;
use App\Models\UserReport;
use App\Support\PermissionCatalog;

class UserReportPolicy
{
    public function view(User $user, UserReport $report): bool
    {
        if ($user->hasPermission(PermissionCatalog::REPORTS_READ_ANY)) {
            return true;
        }

        return $user->hasPermission(PermissionCatalog::REPORTS_READ_SELF)
            && $report->user_id === $user->id;
    }

    public function viewComment(User $user, ReportComment $comment): bool
    {
        $report = $comment->report;

        if ($report === null || ! $this->view($user, $report)) {
            return false;
        }

        if ($comment->is_internal) {
            return $user->hasPermission(PermissionCatalog::REPORTS_READ_ANY);
        }

        return true;
    }

    public function viewAttachment(User $user, ReportAttachment $attachment): bool
    {
        $report = $attachment->report;

        return $report !== null && $this->view($user, $report);
    }
}
