<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $fillable = [
        'user_id',
        'geographic_zone_id',
        'declared_offer_label',
        'declared_subscriber_ref',
        'declared_download_mbps',
        'declared_upload_mbps',
        'subscription_info_verified',
    ];

    protected function casts(): array
    {
        return [
            'declared_download_mbps' => 'float',
            'declared_upload_mbps' => 'float',
            'subscription_info_verified' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GeographicZone::class, 'geographic_zone_id');
    }
}
