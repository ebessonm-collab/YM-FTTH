<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserReport extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'test_session_id',
        'diagnosis_run_id',
        'geographic_zone_id',
        'zone_assignment',
        'category',
        'qualified_category',
        'description',
        'status',
        'subscriber_status_label',
        'priority',
        'diagnosis_snapshot',
        'qualified_at',
        'resolved_at',
        'closed_at',
        'reopen_count',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'diagnosis_snapshot' => 'array',
            'qualified_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'reopen_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TestSession::class, 'test_session_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ReportComment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReportAttachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class)->orderBy('created_at');
    }
}
