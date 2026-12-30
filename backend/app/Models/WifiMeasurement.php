<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WifiMeasurement extends Model
{
    use HasUuids;

    protected $fillable = [
        'test_session_id',
        'available',
        'collection_status',
        'connection_state',
        'connection_state_status',
        'connection_state_source',
        'rssi_dbm',
        'rssi_status',
        'rssi_source',
        'link_speed_mbps',
        'link_speed_status',
        'link_speed_source',
        'frequency_mhz',
        'frequency_status',
        'frequency_source',
        'band_ghz',
        'band_status',
        'band_source',
        'ssid_collected',
        'bssid_collected',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'available' => 'boolean',
            'band_ghz' => 'float',
            'ssid_collected' => 'boolean',
            'bssid_collected' => 'boolean',
            'is_simulated' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TestSession::class, 'test_session_id');
    }
}
