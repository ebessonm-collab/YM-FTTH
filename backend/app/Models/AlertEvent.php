<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class AlertEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'alert_id',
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
        static::creating(function (AlertEvent $event): void {
            $event->created_at ??= now();
        });

        static::updating(function (): void {
            throw new RuntimeException('alert_events is append-only');
        });

        static::deleting(function (): void {
            throw new RuntimeException('alert_events is append-only');
        });
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }
}
