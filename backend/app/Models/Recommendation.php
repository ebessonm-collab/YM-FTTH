<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recommendation extends Model
{
    use HasUuids;

    protected $fillable = [
        'diagnosis_run_id',
        'code',
        'body',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(DiagnosisRun::class, 'diagnosis_run_id');
    }
}
