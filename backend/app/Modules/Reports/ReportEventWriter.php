<?php

namespace App\Modules\Reports;

use App\Models\ReportEvent;
use App\Models\User;
use App\Models\UserReport;

class ReportEventWriter
{
    public static bool $failNextInsert = false;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        UserReport $report,
        ?User $actor,
        string $type,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        array $payload = [],
    ): ReportEvent {
        if (self::$failNextInsert) {
            self::$failNextInsert = false;
            throw new \RuntimeException('report_event_insert_failed');
        }

        return ReportEvent::query()->create([
            'user_report_id' => $report->id,
            'actor_user_id' => $actor?->id,
            'event_type' => $type,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
        ]);
    }
}
