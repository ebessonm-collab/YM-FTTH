<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GeographicZone extends Model
{
    use HasUuids;

    protected $fillable = [
        'code',
        'name',
        'is_simulated',
        'simulation_label',
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
        ];
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(UserProfile::class, 'geographic_zone_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'geographic_zone_id');
    }
}
