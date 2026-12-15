<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriberSubscription extends Model
{
    protected $fillable = [
        'app_user_id',
        'user_id',
        'revenuecat_customer_id',
        'plan_type',
        'product_id',
        'store',
        'status',
        'will_renew',
        'is_trial',
        'original_start_at',
        'current_period_start_at',
        'current_period_end_at',
        'total_paid_months',
        'consecutive_months',
        'subscription_length_months',
        'current_streak_started_at',
        'expired_at',
        'last_event_type',
        'last_event_id',
        'last_event_at',
        'needs_reconciliation',
        'reconciliation_reason',
        'history_source',
        'last_synced_at',
        'environment',
    ];

    protected function casts(): array
    {
        return [
            'will_renew' => 'boolean',
            'is_trial' => 'boolean',
            'needs_reconciliation' => 'boolean',
            'original_start_at' => 'datetime',
            'current_period_start_at' => 'datetime',
            'current_period_end_at' => 'datetime',
            'current_streak_started_at' => 'datetime',
            'expired_at' => 'datetime',
            'last_event_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'total_paid_months' => 'integer',
            'consecutive_months' => 'integer',
            'subscription_length_months' => 'integer',
        ];
    }

    public function appUser(): BelongsTo
    {
        return $this->belongsTo(AppUser::class);
    }

    public function hasAccess(?CarbonInterface $asOf = null): bool
    {
        if (! in_array((string) $this->status, ['active', 'trialing', 'grace', 'billing_retry', 'paused'], true)) {
            return false;
        }

        $asOf = $asOf ?? now();

        return $this->current_period_end_at === null || $this->current_period_end_at->greaterThan($asOf);
    }
}
