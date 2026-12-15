<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointsCreditEvent extends Model
{
    protected $fillable = [
        'user_id',
        'points_added',
        'balance_after',
        'reason',
        'notify_pending',
        'balance_synced_at',
        'push_sent_at',
        'processed_at',
        'attempts',
        'last_error',
        'onesignal_notification_id',
        'campaign_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'notify_pending' => 'boolean',
            'balance_synced_at' => 'datetime',
            'push_sent_at' => 'datetime',
            'processed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('notify_pending', true);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(NotificationCampaign::class, 'campaign_id');
    }

    public function appUser(): ?AppUser
    {
        $userId = trim((string) $this->user_id);
        if ($userId === '') {
            return null;
        }

        return AppUser::query()
            ->where(function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->orWhere('revenuecat_id', $userId)
                    ->orWhere('onesignal_id', $userId);
            })
            ->first();
    }
}
