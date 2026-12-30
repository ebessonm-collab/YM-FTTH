<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends Model
{
    use HasUuids;

    protected $fillable = [
        'geographic_zone_id',
        'title',
        'summary',
        'status',
        'origin',
        'source_alert_id',
        'is_published',
        'published_at',
        'is_simulated',
        'assigned_to',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'is_simulated' => 'boolean',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GeographicZone::class, 'geographic_zone_id');
    }
}
