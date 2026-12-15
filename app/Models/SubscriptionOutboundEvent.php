<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionOutboundEvent extends Model
{
    protected $fillable = [
        'event_id',
        'dedupe_key',
        'event_type',
        'app_user_id',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'last_attempt_at',
        'delivered_at',
        'last_response_status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'last_response_status' => 'integer',
            'next_attempt_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function appUser(): BelongsTo
    {
        return $this->belongsTo(AppUser::class);
    }
}
