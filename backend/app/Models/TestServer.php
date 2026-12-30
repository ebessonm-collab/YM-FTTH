<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestServer extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'base_url',
        'is_active',
        'is_simulated',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_simulated' => 'boolean',
        ];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TestSession::class);
    }
}
