<?php

namespace App\Modules\Reports;

use App\Models\User;
use App\Models\UserReport;
use App\Support\PermissionCatalog;

class ReportPresenter
{
    public function __construct(private readonly ReportAccess $access) {}

    /**
     * @return array<string, mixed>
     */
    public function present(User $user, UserReport $report, bool $detailed = false): array
    {
        $report->loadMissing(['comments', 'attachments', 'events']);
        $canInternal = $this->access->canWriteInternal($user, $report)
            || $user->hasPermission(PermissionCatalog::REPORTS_READ_ZONE)
            || $user->hasPermission(PermissionCatalog::REPORTS_READ_ALL);

        $payload = [
            'id' => $report->id,
            'category' => $report->category,
            'qualified_category' => $report->qualified_category,
            'description' => $report->description,
            'status' => $report->status,
            'subscriber_status_label' => $report->subscriber_status_label ?: ReportCatalog::subscriberLabel($report->status),
            'priority' => $report->priority,
            'zone_id' => $report->geographic_zone_id,
            'zone_assignment' => $report->zone_assignment,
            'test_session_id' => $report->test_session_id,
            'diagnosis_run_id' => $report->diagnosis_run_id,
            'is_simulated' => $report->is_simulated,
            'disclaimer' => ReportCatalog::DISCLAIMER,
            'created_at' => optional($report->created_at)?->toIso8601String(),
            'qualified_at' => optional($report->qualified_at)?->toIso8601String(),
            'resolved_at' => optional($report->resolved_at)?->toIso8601String(),
            'closed_at' => optional($report->closed_at)?->toIso8601String(),
            'reopen_count' => $report->reopen_count,
        ];

        if ($report->zone_assignment === 'non_affecte' && $report->user_id === $user->id) {
            $payload['zone_notice'] = ReportCatalog::UNASSIGNED_NOTICE;
        }

        if (! $detailed) {
            return $payload;
        }

        $payload['diagnosis_snapshot'] = $report->diagnosis_snapshot;
        $payload['comments'] = $report->comments
            ->filter(fn ($comment) => $canInternal || ! $comment->is_internal)
            ->map(fn ($comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'is_internal' => $comment->is_internal,
                'created_at' => optional($comment->created_at)?->toIso8601String(),
            ])
            ->values();
        $payload['attachments'] = $report->attachments->map(fn ($attachment) => [
            'id' => $attachment->id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->detected_mime ?: $attachment->mime_type,
            'size_bytes' => $attachment->size_bytes,
        ])->values();
        $payload['history'] = $report->events
            ->filter(function ($event) use ($canInternal) {
                if ($canInternal) {
                    return true;
                }

                return ($event->payload['is_internal'] ?? false) !== true;
            })
            ->map(fn ($event) => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'created_at' => optional($event->created_at)?->toIso8601String(),
            ])
            ->values();

        return $payload;
    }
}
