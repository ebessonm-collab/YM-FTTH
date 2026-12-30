<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportAttachment extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_report_id',
        'user_id',
        'disk',
        'path',
        'stored_name',
        'original_name',
        'mime_type',
        'detected_mime',
        'size_bytes',
        'sha256',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(UserReport::class, 'user_report_id');
    }
}
