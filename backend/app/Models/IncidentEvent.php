<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class IncidentEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'incident_id',
        'user_id',
        'event_type',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('incident_events is append-only');
        });

        static::deleting(function (): void {
            throw new RuntimeException('incident_events is append-only');
        });
    }
}
