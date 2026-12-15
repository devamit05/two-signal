<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\SubscriberSubscription;
use Carbon\CarbonInterface;

class SubscriptionEventPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function build(
        string $eventId,
        string $eventType,
        AppUser $user,
        SubscriberSubscription $subscription,
        ?string $previousPlanType = null,
        ?CarbonInterface $timestamp = null,
    ): array {
        $consecutive = $subscription->consecutive_months;
        $nextMonth = null;
        if ($consecutive !== null && $consecutive > 0 && ! $subscription->needs_reconciliation) {
            $nextMonth = $consecutive + 1;
        }

        return [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'timestamp' => self::iso($timestamp ?? now()) ?? now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'user_id' => (string) $user->user_id,
            'revenuecat_customer_id' => (string) ($subscription->revenuecat_customer_id ?: $user->revenuecat_id),
            'subscription' => [
                'type' => $subscription->plan_type,
                'status' => $subscription->status,
                'will_renew' => (bool) $subscription->will_renew,
                'original_start_date' => self::iso($subscription->original_start_at),
                'current_period_start' => self::iso($subscription->current_period_start_at),
                'current_period_end' => self::iso($subscription->current_period_end_at),
                'total_paid_months' => $subscription->needs_reconciliation ? null : $subscription->total_paid_months,
                'consecutive_months' => $subscription->needs_reconciliation ? null : $subscription->consecutive_months,
                'subscription_length_months' => $subscription->needs_reconciliation ? null : $subscription->subscription_length_months,
                'next_subscription_month' => $nextMonth,
                'product_id' => $subscription->product_id,
                'store' => $subscription->store,
                'is_trial' => (bool) $subscription->is_trial,
                'expired_at' => self::iso($subscription->expired_at),
                'previous_plan_type' => $previousPlanType,
                'history_complete' => ! $subscription->needs_reconciliation,
                'environment' => $subscription->environment,
            ],
        ];
    }

    public static function iso(?CarbonInterface $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
