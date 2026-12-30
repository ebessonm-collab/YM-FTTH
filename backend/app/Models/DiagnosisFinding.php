<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosisFinding extends Model
{
    use HasUuids;

    protected $fillable = [
        'diagnosis_run_id',
        'code',
        'label',
        'confidence',
        'evidence',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'evidence' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DiagnosisRun::class, 'diagnosis_run_id');
    }
}
