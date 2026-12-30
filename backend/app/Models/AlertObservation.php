<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertObservation extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'alert_id',
        'observed_at',
        'distinct_subscribers',
        'sample_size',
        'abnormal_ratio',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'observed_at' => 'datetime',
            'created_at' => 'datetime',
            'distinct_subscribers' => 'integer',
            'sample_size' => 'integer',
            'abnormal_ratio' => 'float',
            'payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AlertObservation $observation): void {
            $observation->created_at ??= now();
        });
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }
}
