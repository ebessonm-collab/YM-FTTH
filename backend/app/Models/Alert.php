<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Alert extends Model
{
    use HasUuids;

    public const SIMULATION_NOTICE = 'Simulation — données fictives';

    protected $fillable = [
        'geographic_zone_id',
        'alert_type',
        'rule_code',
        'config_version',
        'status',
        'episode_state',
        'observation_state',
        'priority',
        'confidence',
        'distinct_subscribers',
        'source',
        'is_simulated',
        'simulation_label',
        'assigned_to',
        'window_started_at',
        'last_observed_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'distinct_subscribers' => 'integer',
            'is_simulated' => 'boolean',
            'window_started_at' => 'datetime',
            'last_observed_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GeographicZone::class, 'geographic_zone_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(AlertEvidence::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(AlertComment::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(AlertObservation::class)->orderBy('observed_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AlertEvent::class)->orderBy('created_at');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
