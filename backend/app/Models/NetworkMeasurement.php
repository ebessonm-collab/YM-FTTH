<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkMeasurement extends Model
{
    use HasUuids;

    protected $fillable = [
        'test_session_id',
        'download_mbps',
        'upload_mbps',
        'rtt_ms',
        'http_response_time_variation_ms',
        'http_response_time_variation_available',
        'http_response_time_variation_method',
        'packet_loss_pct',
        'packet_loss_available',
        'packet_loss_unavailable_reason',
        'server_response_quality',
        'measurement_server_status',
        'measurement_server_status_source',
        'source',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'download_mbps' => 'float',
            'upload_mbps' => 'float',
            'rtt_ms' => 'float',
            'http_response_time_variation_ms' => 'float',
            'http_response_time_variation_available' => 'boolean',
            'packet_loss_pct' => 'float',
            'packet_loss_available' => 'boolean',
            'is_simulated' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TestSession::class, 'test_session_id');
    }
}
