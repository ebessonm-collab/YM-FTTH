<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiagnosisRun extends Model
{
    use HasUuids;

    protected $fillable = [
        'test_session_id',
        'conclusion_code',
        'diagnostic_status',
        'conclusion_label',
        'confidence',
        'engine_version',
        'ruleset_version',
        'measurement_server_status',
        'disclaimer',
        'limitations',
        'observed_values',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'limitations' => 'array',
            'observed_values' => 'array',
            'payload' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TestSession::class, 'test_session_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(DiagnosisFinding::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }
}
