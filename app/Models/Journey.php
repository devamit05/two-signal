<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Journey extends Model
{
    protected $fillable = [
        'key',
        'name',
        'state',
        'trigger',
        'steps',
        'reentry_seconds',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => 'array',
            'steps' => 'array',
        ];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(JourneyEnrollment::class);
    }
}
