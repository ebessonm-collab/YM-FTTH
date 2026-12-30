<?php

namespace App\Modules\Reports;

use App\Models\InAppNotification;
use App\Models\UserReport;

class ReportNotifier
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function notify(UserReport $report, string $type, string $title, string $body, array $payload = []): void
    {
        InAppNotification::query()->create([
            'user_id' => $report->user_id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'payload' => array_merge([
                'report_id' => $report->id,
                'channel' => 'in_app',
                'is_simulated' => (bool) $report->is_simulated,
            ], $payload),
        ]);
    }
}
