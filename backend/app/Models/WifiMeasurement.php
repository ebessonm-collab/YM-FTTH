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
        'rssi_dbm',
        'band_ghz',
        'ssid_collected',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'available' => 'boolean',
            'band_ghz' => 'float',
            'ssid_collected' => 'boolean',
            'is_simulated' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TestSession::class, 'test_session_id');
    }
}
