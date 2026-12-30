<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class ReportEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_report_id',
        'actor_user_id',
        'event_type',
        'from_status',
        'to_status',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReportEvent $event): void {
            $event->created_at ??= now();
        });

        static::updating(function (): void {
            throw new RuntimeException('report_events is append-only');
        });

        static::deleting(function (): void {
            throw new RuntimeException('report_events is append-only');
        });
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(UserReport::class, 'user_report_id');
    }
}
