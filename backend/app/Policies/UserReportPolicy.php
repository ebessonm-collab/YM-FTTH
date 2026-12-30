<?php

namespace App\Policies;

use App\Models\ReportAttachment;
use App\Models\ReportComment;
use App\Models\User;
use App\Models\UserReport;
use App\Modules\Reports\ReportAccess;

class UserReportPolicy
{
    public function __construct(private readonly ReportAccess $access) {}

    public function view(User $user, UserReport $report): bool
    {
        return $this->access->canView($user, $report);
    }

    public function viewComment(User $user, ReportComment $comment): bool
    {
        $report = $comment->report;

        if ($report === null || ! $this->view($user, $report)) {
            return false;
        }

        if ($comment->is_internal) {
            return $this->access->canWriteInternal($user, $report)
                || $this->access->canQualify($user, $report)
                || $user->hasPermission('reports.read.zone')
                || $user->hasPermission('reports.read.all');
        }

        return true;
    }

    public function viewAttachment(User $user, ReportAttachment $attachment): bool
    {
        $report = $attachment->report;

        return $report !== null && $this->view($user, $report);
    }
}
