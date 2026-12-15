<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DealRetailer extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'api_id',
        'active',
        'last_fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_fetched_at' => 'datetime',
        ];
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'api_id', 'api_id');
    }
}
