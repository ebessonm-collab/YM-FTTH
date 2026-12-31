<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends Model
{
    use HasUuids;

    public const SIMULATION_NOTICE = 'Simulation — données fictives';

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

    public function comments(): HasMany
    {
        return $this->hasMany(IncidentComment::class)->orderBy('created_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(IncidentEvent::class)->orderBy('created_at');
    }

    public function reports(): BelongsToMany
    {
        return $this->belongsToMany(UserReport::class, 'incident_reports', 'incident_id', 'user_report_id');
    }

    public function alerts(): BelongsToMany
    {
        return $this->belongsToMany(Alert::class, 'incident_alerts', 'incident_id', 'alert_id');
    }
}
