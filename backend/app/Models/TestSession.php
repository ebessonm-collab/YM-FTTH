<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TestSession extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'test_server_id',
        'geographic_zone_id',
        'zone_source',
        'device_id',
        'status',
        'measurement_token_hash',
        'measurement_token_jti',
        'expires_at',
        'started_at',
        'finished_at',
        'client_conditions',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'client_conditions' => 'array',
            'is_simulated' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(TestServer::class, 'test_server_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GeographicZone::class, 'geographic_zone_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    public function networkMeasurement(): HasOne
    {
        return $this->hasOne(NetworkMeasurement::class);
    }

    public function wifiMeasurement(): HasOne
    {
        return $this->hasOne(WifiMeasurement::class);
    }

    public function diagnosisRun(): HasOne
    {
        return $this->hasOne(DiagnosisRun::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
