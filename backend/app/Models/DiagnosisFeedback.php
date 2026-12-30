<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosisFeedback extends Model
{
    use HasUuids;

    protected $table = 'diagnosis_feedback';

    protected $fillable = [
        'diagnosis_run_id',
        'user_id',
        'rating',
        'comment',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(DiagnosisRun::class, 'diagnosis_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
