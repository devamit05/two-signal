<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PushDevice extends Model
{
    protected $fillable = [
        'app_user_id',
        'revenuecat_id',
        'firebase_uid',
        'platform',
        'token',
        'app_version',
        'locale',
        'permission_status',
        'last_seen_at',
        'disabled_at',
        'disabled_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    public function appUser(): BelongsTo
    {
        return $this->belongsTo(AppUser::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(PushDelivery::class);
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereNull('disabled_at');
    }
}
