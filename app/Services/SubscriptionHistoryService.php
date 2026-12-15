<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\RevenueCatWebhookEvent;
use App\Models\SubscriberSubscription;
use App\Models\SubscriptionOutboundEvent;
use App\Models\SubscriptionPeriod;
use App\Support\SubscriptionEventPayload;
use App\Support\SubscriptionLength;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionHistoryService
{
    public function __construct(
        protected RevenueCatService $revenueCat,
    ) {}

    public function ingestWebhookEvent(RevenueCatWebhookEvent $record): string
    {
        $payload = is_array($record->payload) ? $record->payload : [];
        $event = is_array($payload['event'] ?? null) ? $payload['event'] : $payload;
        $environment = strtolower((string) ($event['environment'] ?? ''));

        if ($environment === 'sandbox' && ! config('subscription_events.include_sandbox')) {
            $record->forceFill([
                'processed_at' => now(),
                'last_error' => 'ignored_sandbox',
            ])->save();

            return 'ignored_sandbox';
        }

        $type = strtoupper((string) ($event['type'] ?? $record->type));
        $handled = [
            'INITIAL_PURCHASE', 'RENEWAL', 'CANCELLATION', 'UNCANCELLATION', 'EXPIRATION',
            'BILLING_ISSUE', 'PRODUCT_CHANGE', 'SUBSCRIPTION_PAUSED', 'SUBSCRIPTION_EXTENDED',
            'NON_RENEWING_PURCHASE', 'REFUND',
        ];
        if (! in_array($type, $handled, true)) {
            $record->forceFill([
                'processed_at' => now(),
                'last_error' => 'ignored_type',
            ])->save();

            return 'ignored_type';
        }

        $user = $this->findUser($event);
        if ($user === null) {
            $record->forceFill([
                'attempts' => (int) $record->attempts + 1,
                'last_error' => 'unmatched',
            ])->save();

            return 'unmatched';
        }

        if (! filled($user->revenuecat_id)) {
            $appUserId = trim((string) ($event['app_user_id'] ?? ''));
            if ($appUserId !== '') {
                $user->revenuecat_id = $appUserId;
                $user->save();
            }
        }

        try {
            DB::transaction(function () use ($user, $event, $record, $type) {
                $this->applyWebhook($user, $event, $record, $type);
                $record->forceFill([
                    'processed_at' => now(),
                    'last_error' => null,
                ])->save();
            });
        } catch (\Throwable $exception) {
            $record->forceFill([
                'attempts' => (int) $record->attempts + 1,
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            return 'error';
        }

        return 'processed';
    }

    /**
     * @return array{processed: int, unmatched: int, ignored: int, errors: int}
     */
    public function processPendingWebhooks(int $limit = 100): array
    {
        $stats = ['processed' => 0, 'unmatched' => 0, 'ignored' => 0, 'errors' => 0];

        RevenueCatWebhookEvent::query()
            ->whereNull('processed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (RevenueCatWebhookEvent $event) use (&$stats) {
                $result = $this->ingestWebhookEvent($event);
                match ($result) {
                    'processed' => $stats['processed']++,
                    'unmatched' => $stats['unmatched']++,
                    'error' => $stats['errors']++,
                    default => $stats['ignored']++,
                };
            });

        return $stats;
    }

    /**
     * @return array<string, mixed>
     */
    public function ingestFromApi(
        AppUser $user,
        string $source = 'api_backfill',
        bool $emitEvents = false,
        bool $dryRun = false,
    ): array {
        $email = $this->emailFor($user);

        try {
            $customer = $this->revenueCat->customerForAppUser($user);
        } catch (\Throwable $exception) {
            return $this->resultRow('unresolved', $user, $email, error: $exception->getMessage());
        }

        if ($customer === null) {
            return $this->resultRow('unresolved', $user, $email, error: 'RevenueCat customer not found');
        }

        $subscriptions = $this->revenueCat->subscriptionsForCustomer($customer);
        $built = $this->buildPeriodsFromSubscriptions($subscriptions);
        $length = SubscriptionLength::fromPeriods(
            $built['periods'],
            (int) config('subscription_events.streak_gap_days', 3),
        );
        $customerId = trim((string) ($customer['id'] ?? $user->revenuecat_id ?? ''));
        $best = $this->revenueCat->bestSubscriptionForCustomer($customer);
        $signals = $best !== null ? $this->signalsFromSubscription($best, $customerId) : [];
        $signals['revenuecat_customer_id'] = $customerId;

        if ($dryRun) {
            return $this->resultRow(
                'updated',
                $user,
                $email,
                revenuecatId: $customerId,
                months: $built['flag'] ? null : $length['total_paid_months'],
                started: $length['original_start_at'],
                flagged: $built['flag'] !== null,
                reason: $built['flag'],
            );
        }

        if ($customerId !== '' && $customerId !== (string) $user->revenuecat_id) {
            $user->revenuecat_id = $customerId;
        }
        $tags = is_array($user->tags) ? $user->tags : [];
        $user->tags = array_merge($tags, $this->revenueCat->planTagsFromCustomer($customer));
        $user->save();

        $emission = $this->persistApiPeriods($user, $built['periods'], $source, $built['authoritative']);
        $this->recompute(
            $user,
            $signals,
            $emitEvents,
            $source,
            $built['flag'],
            $emitEvents ? $emission : null,
            true,
        );

        $subscription = $user->subscription()->first();

        return $this->resultRow(
            'updated',
            $user,
            $email,
            revenuecatId: $customerId,
            months: $subscription?->subscription_length_months,
            started: $subscription?->original_start_at,
            flagged: (bool) $subscription?->needs_reconciliation,
            reason: $subscription?->reconciliation_reason,
        );
    }

    /**
     * @return array{checked: int, updated: int, skipped: int, unresolved: int, flagged: int, rows: list<array<string, mixed>>}
     */
    public function backfill(?string $onlyUserId, bool $dryRun, bool $onlyMissing, bool $emitEvents): array
    {
        $stats = [
            'checked' => 0,
            'updated' => 0,
            'skipped' => 0,
            'unresolved' => 0,
            'flagged' => 0,
            'rows' => [],
        ];

        $query = AppUser::query()->orderBy('id');
        if ($onlyUserId !== null && $onlyUserId !== '') {
            $query->where('user_id', $onlyUserId);
        } else {
            $query->where(function (Builder $query) {
                $query->where(function (Builder $query) {
                    $query->whereNotNull('revenuecat_id')->where('revenuecat_id', '!=', '');
                })->orWhere('is_subscriber', true)
                    ->orWhere('tags', 'like', '%subscription_status%');
            });
        }
        if ($onlyMissing) {
            $query->whereDoesntHave('subscription');
        }

        $query->chunkById(50, function ($users) use (&$stats, $dryRun, $emitEvents) {
            foreach ($users as $user) {
                $stats['checked']++;
                $row = $this->ingestFromApi($user, 'api_backfill', $emitEvents, $dryRun);
                $stats['rows'][] = $row;
                match ($row['status'] ?? '') {
                    'updated' => $stats['updated']++,
                    'skipped' => $stats['skipped']++,
                    default => $stats['unresolved']++,
                };
                if (! empty($row['flagged'])) {
                    $stats['flagged']++;
                }
            }
        });

        return $stats;
    }

    /**
     * @return array{webhooks: array<string, int>, ending_soon: int, retention: int, refreshed: int, unresolved: int}
     */
    public function reconcile(): array
    {
        $webhooks = $this->processPendingWebhooks();
        $endingSoon = $this->scanEndingSoon();
        $retention = $this->scanRetention();
        $refreshed = 0;
        $unresolved = 0;

        if ($this->revenueCat->isConfigured()) {
            $staleBefore = now()->subDays((int) config('subscription_events.reconcile_stale_days', 7));
            SubscriberSubscription::query()
                ->where(function (Builder $query) use ($staleBefore) {
                    $query->where('needs_reconciliation', true)
                        ->orWhere(function (Builder $query) {
                            $query->whereNotNull('current_period_end_at')
                                ->where('current_period_end_at', '<', now())
                                ->where('status', '!=', 'expired');
                        })
                        ->orWhereNull('last_synced_at')
                        ->orWhere('last_synced_at', '<', $staleBefore);
                })
                ->orderBy('id')
                ->each(function (SubscriberSubscription $subscription) use (&$refreshed, &$unresolved) {
                    $user = $subscription->appUser;
                    if ($user === null) {
                        return;
                    }
                    $result = $this->ingestFromApi($user, 'reconcile', true, false);
                    if (($result['status'] ?? '') === 'updated') {
                        $refreshed++;
                    } else {
                        $unresolved++;
                    }
                });
        }

        $endingSoon += $this->scanEndingSoon();
        $retention += $this->scanRetention();

        return [
            'webhooks' => $webhooks,
            'ending_soon' => $endingSoon,
            'retention' => $retention,
            'refreshed' => $refreshed,
            'unresolved' => $unresolved,
        ];
    }

    public function scanEndingSoon(): int
    {
        $days = (int) config('subscription_events.ending_soon_days', 5);
        $created = 0;

        SubscriberSubscription::query()
            ->with('appUser')
            ->where('plan_type', 'monthly')
            ->where('is_trial', false)
            ->whereIn('status', ['active', 'grace', 'billing_retry', 'paused'])
            ->whereNotNull('current_period_end_at')
            ->where('current_period_end_at', '>', now())
            ->where('current_period_end_at', '<=', now()->copy()->addDays($days))
            ->orderBy('id')
            ->each(function (SubscriberSubscription $subscription) use (&$created) {
                $user = $subscription->appUser;
                if ($user === null || ! $subscription->hasAccess()) {
                    return;
                }
                $end = SubscriptionEventPayload::iso($subscription->current_period_end_at);
                $key = 'ending_soon:'.$this->customerKey($user, $subscription).':'.$end;
                if ($this->queueEvent($user, $subscription, 'subscription_ending_soon', $key)) {
                    $created++;
                }
            });

        return $created;
    }

    public function scanRetention(): int
    {
        $created = 0;
        $cutoff = now()->subMonths((int) config('subscription_events.retention_months', 12));

        SubscriberSubscription::query()
            ->with('appUser')
            ->where('status', 'expired')
            ->whereNotNull('expired_at')
            ->where('expired_at', '<=', $cutoff)
            ->orderBy('id')
            ->each(function (SubscriberSubscription $subscription) use (&$created) {
                $user = $subscription->appUser;
                if ($user === null) {
                    return;
                }
                $expired = SubscriptionEventPayload::iso($subscription->expired_at) ?? 'unknown';
                $key = 'retention:'.$this->customerKey($user, $subscription).':'.$expired;
                if ($this->queueEvent($user, $subscription, 'subscription_retention_elapsed', $key)) {
                    $created++;
                }
            });

        return $created;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function applyWebhook(AppUser $user, array $event, RevenueCatWebhookEvent $record, string $type): void
    {
        $existing = $user->subscription()->first();
        $incomingAt = $this->revenueCat->carbonFromRevenueCatTime($event['event_timestamp_ms'] ?? null) ?? now();
        $stale = $existing !== null
            && $existing->last_event_at !== null
            && $incomingAt->lt($existing->last_event_at);

        $signals = [
            'revenuecat_customer_id' => (string) ($user->revenuecat_id ?: ($event['app_user_id'] ?? '')),
            'store' => $this->storeFromEvent($event),
            'environment' => strtolower((string) ($event['environment'] ?? 'production')) ?: 'production',
            'last_event_type' => $type,
            'last_event_id' => (string) ($event['id'] ?? $record->rc_event_id),
            'last_event_at' => $incomingAt,
        ];

        $emission = null;
        if (in_array($type, ['INITIAL_PURCHASE', 'RENEWAL', 'NON_RENEWING_PURCHASE'], true)) {
            $emission = $this->upsertPeriodFromWebhook($user, $event);
            $signals['status'] = strtoupper((string) ($event['period_type'] ?? '')) === 'TRIAL' ? 'trialing' : 'active';
            $signals['will_renew'] = true;
            $signals['current_period_start_at'] = $emission['starts_at'];
            $signals['current_period_end_at'] = $emission['ends_at'];
            $signals['plan_type'] = $emission['plan_type'];
            $signals['product_id'] = $emission['product_id'];
        }

        if ($type === 'PRODUCT_CHANGE') {
            $productId = trim((string) ($event['new_product_id'] ?? $event['product_id'] ?? ''));
            if ($productId !== '') {
                $signals['product_id'] = $productId;
                $signals['plan_type'] = $this->revenueCat->planTypeForProduct($productId);
            }
        }

        if ($type === 'CANCELLATION' || $type === 'REFUND') {
            $reason = strtoupper((string) ($event['cancel_reason'] ?? ''));
            $isRefund = $type === 'REFUND' || $reason === 'CUSTOMER_SUPPORT';
            if ($isRefund) {
                $this->markRefunded($user, $event, $incomingAt);
                $signals['status'] = 'expired';
                $signals['will_renew'] = false;
                $signals['expired_at'] = $incomingAt;
                $signals['refund'] = true;
            } else {
                $signals['will_renew'] = false;
                $end = $this->revenueCat->carbonFromRevenueCatTime($event['expiration_at_ms'] ?? null);
                if ($end !== null) {
                    $signals['current_period_end_at'] = $end;
                }
                $stillActive = $end === null || $end->greaterThan($incomingAt);
                if ($stillActive) {
                    $previousStatus = (string) ($existing?->status ?? 'active');
                    $signals['status'] = $previousStatus === 'trialing' ? 'trialing' : 'active';
                } else {
                    $signals['status'] = 'expired';
                    $signals['expired_at'] = $end;
                }
            }
        }

        if ($type === 'UNCANCELLATION') {
            $signals['will_renew'] = true;
            $previousStatus = (string) ($existing?->status ?? 'active');
            $signals['status'] = $previousStatus === 'expired' ? 'active' : ($previousStatus !== '' ? $previousStatus : 'active');
        }

        if ($type === 'EXPIRATION') {
            $expiredAt = $this->revenueCat->carbonFromRevenueCatTime($event['expiration_at_ms'] ?? null) ?? $incomingAt;
            $signals['status'] = 'expired';
            $signals['will_renew'] = false;
            $signals['expired_at'] = $expiredAt;
            $signals['current_period_end_at'] = $expiredAt;
        }

        if ($type === 'BILLING_ISSUE') {
            $signals['status'] = 'billing_retry';
        }

        if ($type === 'SUBSCRIPTION_PAUSED') {
            $signals['status'] = 'paused';
            $pauseEnd = $this->upsertPause($user, $event, $incomingAt);
            if ($pauseEnd !== null) {
                $signals['current_period_end_at'] = $pauseEnd;
            }
        }

        if ($type === 'SUBSCRIPTION_EXTENDED') {
            $end = $this->revenueCat->carbonFromRevenueCatTime($event['expiration_at_ms'] ?? null);
            if ($end !== null) {
                $signals['current_period_end_at'] = $end;
                $period = $user->subscriptionPeriods()->whereNull('refunded_at')->orderByDesc('starts_at')->first();
                if ($period !== null) {
                    $period->ends_at = $end;
                    $period->save();
                }
            }
        }

        if ($stale) {
            unset(
                $signals['status'],
                $signals['will_renew'],
                $signals['expired_at'],
                $signals['current_period_start_at'],
                $signals['current_period_end_at'],
                $signals['plan_type'],
                $signals['product_id'],
            );
            $signals['last_event_type'] = $existing->last_event_type;
            $signals['last_event_id'] = $existing->last_event_id;
            $signals['last_event_at'] = $existing->last_event_at;
            $emission = null;
        } elseif ($this->revenueCat->isConfigured()) {
            $this->overlayApiSignals($user, $signals);
        }

        $this->recompute($user, $signals, true, 'webhook', null, $emission, ! $stale);

        if (! $stale) {
            app(JourneyEnroller::class)->enroll($user->fresh() ?? $user, $type);
        }
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>|null  $emission
     */
    private function recompute(
        AppUser $user,
        array $signals,
        bool $emitEvents,
        string $source,
        ?string $flagReason,
        ?array $emission,
        bool $applyTransitions,
    ): SubscriberSubscription {
        $subscription = SubscriberSubscription::query()->firstOrNew(['app_user_id' => $user->id]);
        $before = $subscription->exists ? [
            'status' => $subscription->status,
            'will_renew' => (bool) $subscription->will_renew,
        ] : null;

        $periods = SubscriptionPeriod::query()->where('app_user_id', $user->id)->orderBy('starts_at')->get();
        $length = SubscriptionLength::fromPeriods(
            $periods->map(fn (SubscriptionPeriod $period) => $period->toLengthArray())->all(),
            (int) config('subscription_events.streak_gap_days', 3),
        );

        $keepExistingFlag = $flagReason === null && $source === 'webhook' && $subscription->exists && $subscription->needs_reconciliation;
        $flag = $flagReason ?? ($keepExistingFlag ? $subscription->reconciliation_reason : null);
        $flagged = $flag !== null;

        /** @var SubscriptionPeriod|null $current */
        $current = $periods
            ->filter(fn (SubscriptionPeriod $period) => $period->refunded_at === null)
            ->sortByDesc(fn (SubscriptionPeriod $period) => $period->starts_at?->getTimestamp() ?? 0)
            ->first();

        $status = $signals['status'] ?? $subscription->status ?? $this->deriveStatus($current);
        $willRenew = array_key_exists('will_renew', $signals) ? (bool) $signals['will_renew'] : (bool) $subscription->will_renew;
        $periodStart = $signals['current_period_start_at'] ?? $current?->starts_at;
        $periodEnd = $signals['current_period_end_at'] ?? $current?->ends_at;
        $isTrial = $status === 'trialing'
            || ($current !== null && $current->period_type === 'trial' && ($current->ends_at === null || $current->ends_at->isFuture()));

        $expiredAt = $subscription->expired_at;
        if ($status === 'expired') {
            $expiredAt = $signals['expired_at'] ?? $subscription->expired_at ?? $periodEnd ?? now();
        } elseif (in_array((string) $status, ['active', 'trialing', 'grace', 'billing_retry', 'paused'], true)) {
            $expiredAt = null;
        }

        $subscription->fill([
            'user_id' => (string) $user->user_id,
            'revenuecat_customer_id' => $signals['revenuecat_customer_id'] ?? $subscription->revenuecat_customer_id ?? $user->revenuecat_id,
            'plan_type' => $signals['plan_type'] ?? $current?->plan_type ?? $subscription->plan_type,
            'product_id' => $signals['product_id'] ?? $current?->product_id ?? $subscription->product_id,
            'store' => $signals['store'] ?? $subscription->store,
            'status' => $status,
            'will_renew' => $willRenew,
            'is_trial' => $isTrial,
            'original_start_at' => $length['original_start_at'],
            'current_period_start_at' => $periodStart,
            'current_period_end_at' => $periodEnd,
            'total_paid_months' => $flagged ? null : $length['total_paid_months'],
            'consecutive_months' => $flagged ? null : $length['consecutive_months'],
            'subscription_length_months' => $flagged ? null : $length['total_paid_months'],
            'current_streak_started_at' => $length['current_streak_started_at'],
            'expired_at' => $expiredAt,
            'last_event_type' => $signals['last_event_type'] ?? $subscription->last_event_type,
            'last_event_id' => $signals['last_event_id'] ?? $subscription->last_event_id,
            'last_event_at' => $signals['last_event_at'] ?? $subscription->last_event_at,
            'needs_reconciliation' => $flagged,
            'reconciliation_reason' => $flag,
            'history_source' => $source,
            'last_synced_at' => now(),
            'environment' => $signals['environment'] ?? $current?->environment ?? $subscription->environment,
        ]);
        $subscription->save();
        $this->mirrorUser($user, $subscription);

        if ($emitEvents) {
            $fresh = $subscription->fresh() ?? $subscription;
            if ($emission !== null && ($emission['is_new_paid'] ?? false)) {
                $this->emitForNewPeriod($user, $fresh, $emission);
            }
            if ($applyTransitions && $before !== null) {
                $this->emitTransitions($user, $fresh, $before, (bool) ($signals['refund'] ?? false));
            }
        }

        return $subscription;
    }

    /**
     * @param  array<string, mixed>  $emission
     */
    private function emitForNewPeriod(AppUser $user, SubscriberSubscription $subscription, array $emission): void
    {
        $customer = $this->customerKey($user, $subscription);
        $startIso = (string) ($emission['period_start_iso'] ?? '');
        $priorPaid = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->where('paid_months', '>', 0)
            ->where('starts_at', '<', $emission['starts_at'])
            ->exists();

        if (! $priorPaid) {
            $this->queueEvent($user, $subscription, 'subscription_started', 'started:'.$customer);
        } elseif (! empty($emission['streak_reset'])) {
            $this->queueEvent($user, $subscription, 'subscription_reactivated', 'reactivated:'.$customer.':'.$startIso);
        } else {
            $this->queueEvent($user, $subscription, 'subscription_renewed', 'renewed:'.$customer.':'.$startIso);
        }

        $previousPlan = $emission['previous_plan'] ?? null;
        if (! empty($emission['plan_changed']) && is_string($previousPlan) && $previousPlan !== '') {
            $this->queueEvent(
                $user,
                $subscription,
                'subscription_plan_changed',
                'plan_changed:'.$customer.':'.$startIso,
                $previousPlan,
            );
        }
    }

    /**
     * @param  array{status: ?string, will_renew: bool}  $before
     */
    private function emitTransitions(AppUser $user, SubscriberSubscription $subscription, array $before, bool $refund): void
    {
        $customer = $this->customerKey($user, $subscription);
        if ($before['will_renew'] && ! $subscription->will_renew && $subscription->hasAccess() && ! $refund) {
            $end = SubscriptionEventPayload::iso($subscription->current_period_end_at) ?? 'open';
            $this->queueEvent($user, $subscription, 'subscription_cancelled', 'cancelled:'.$customer.':'.$end);
        }

        if (($before['status'] ?? null) !== 'expired' && $subscription->status === 'expired') {
            $expired = SubscriptionEventPayload::iso($subscription->expired_at) ?? 'unknown';
            $this->queueEvent($user, $subscription, 'subscription_expired', 'expired:'.$customer.':'.$expired);
        }
    }

    public function queueEvent(
        AppUser $user,
        SubscriberSubscription $subscription,
        string $type,
        string $dedupeKey,
        ?string $previousPlan = null,
    ): bool {
        if (SubscriptionOutboundEvent::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return false;
        }

        $eventId = (string) Str::uuid();
        $payload = SubscriptionEventPayload::build($eventId, $type, $user, $subscription, $previousPlan);

        try {
            SubscriptionOutboundEvent::query()->create([
                'event_id' => $eventId,
                'dedupe_key' => $dedupeKey,
                'event_type' => $type,
                'app_user_id' => $user->id,
                'payload' => $payload,
                'status' => 'pending',
                'attempts' => 0,
                'next_attempt_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function upsertPeriodFromWebhook(AppUser $user, array $event): array
    {
        $productId = trim((string) ($event['product_id'] ?? ''));
        if ($productId === '') {
            $productId = 'unknown';
        }
        $plan = $this->revenueCat->planTypeForProduct($productId);
        $periodType = $this->mapPeriodType((string) ($event['period_type'] ?? 'normal'));
        $start = $this->revenueCat->carbonFromRevenueCatTime($event['purchased_at_ms'] ?? null) ?? now();
        $end = $this->revenueCat->carbonFromRevenueCatTime($event['expiration_at_ms'] ?? null);
        $paid = $this->paidMonths($periodType, $plan);
        $txn = trim((string) ($event['transaction_id'] ?? ''));
        if ($txn === '') {
            $txn = 'webhook:'.($event['id'] ?? $start->getTimestamp());
        }
        $customerId = (string) ($user->revenuecat_id ?: ($event['app_user_id'] ?? $user->user_id));

        $period = $this->findPeriod($customerId, $txn, $productId, $start);
        $isNew = $period === null;
        if ($period === null) {
            $period = new SubscriptionPeriod([
                'app_user_id' => $user->id,
                'source' => 'webhook',
            ]);
        }

        $this->truncateOverlap($user, $period, $start);

        $previousPaid = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->where('paid_months', '>', 0)
            ->when($period->exists, fn (Builder $query) => $query->where('id', '!=', $period->id))
            ->where('starts_at', '<', $start)
            ->orderByDesc('starts_at')
            ->first();

        if (! $period->exists) {
            $period->store_transaction_id = $txn;
            $period->starts_at = $start;
            $period->source = 'webhook';
        } elseif (str_starts_with((string) $period->store_transaction_id, 'synth:') || str_starts_with((string) $period->store_transaction_id, 'webhook:')) {
            $period->store_transaction_id = $txn;
        }

        $period->fill([
            'app_user_id' => $user->id,
            'revenuecat_customer_id' => $customerId,
            'rc_subscription_id' => trim((string) ($event['original_transaction_id'] ?? '')) ?: $period->rc_subscription_id,
            'product_id' => $productId,
            'plan_type' => $plan,
            'period_type' => $periodType,
            'ends_at' => $end ?? $period->ends_at,
            'paid_months' => $paid,
            'environment' => strtolower((string) ($event['environment'] ?? 'production')),
        ]);
        $period->save();

        $laterPaid = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->where('paid_months', '>', 0)
            ->where('starts_at', '>', $period->starts_at)
            ->exists();

        $gapDays = (int) config('subscription_events.streak_gap_days', 3);
        $streakReset = $previousPaid !== null
            && $previousPaid->ends_at !== null
            && $start->gt($previousPaid->ends_at->copy()->addDays($gapDays));
        $planChanged = $previousPaid !== null && $previousPaid->plan_type !== $plan;

        return [
            'is_new_paid' => $isNew && $paid > 0 && ! $laterPaid,
            'plan_changed' => $planChanged && $isNew && $paid > 0 && ! $laterPaid,
            'previous_plan' => $planChanged ? $previousPaid->plan_type : null,
            'streak_reset' => $streakReset,
            'starts_at' => $period->starts_at,
            'ends_at' => $period->ends_at,
            'plan_type' => $plan,
            'product_id' => $productId,
            'period_start_iso' => SubscriptionEventPayload::iso($period->starts_at),
        ];
    }

    private function truncateOverlap(AppUser $user, SubscriptionPeriod $current, CarbonInterface $start): void
    {
        $previous = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->when($current->exists, fn (Builder $query) => $query->where('id', '!=', $current->id))
            ->where('starts_at', '<', $start)
            ->where('ends_at', '>', $start)
            ->orderByDesc('starts_at')
            ->first();

        if ($previous === null) {
            return;
        }

        $previous->ends_at = $start;
        if ($previous->plan_type === 'annual') {
            $previous->paid_months = $this->wholeMonthsBetween($previous->starts_at, $start);
        }
        $previous->save();
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function markRefunded(AppUser $user, array $event, CarbonInterface $at): void
    {
        $txn = trim((string) ($event['transaction_id'] ?? ''));
        $period = null;
        if ($txn !== '') {
            $period = SubscriptionPeriod::query()
                ->where('app_user_id', $user->id)
                ->where('store_transaction_id', $txn)
                ->first();
        }
        $period ??= SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->orderByDesc('starts_at')
            ->first();

        if ($period === null) {
            return;
        }

        $period->refunded_at = $at;
        $period->paid_months = 0;
        $period->save();
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function upsertPause(AppUser $user, array $event, CarbonInterface $start): ?CarbonInterface
    {
        $end = $this->revenueCat->carbonFromRevenueCatTime($event['auto_resume_at_ms'] ?? null) ?? $start->copy()->addMonth();
        $customerId = (string) ($user->revenuecat_id ?: ($event['app_user_id'] ?? $user->user_id));
        $txn = 'pause:'.($event['id'] ?? $start->getTimestamp());
        $productId = trim((string) ($event['product_id'] ?? 'paused'));
        if ($productId === '') {
            $productId = 'paused';
        }

        $period = $this->findPeriod($customerId, $txn, $productId, $start) ?? new SubscriptionPeriod([
            'app_user_id' => $user->id,
            'source' => 'webhook',
            'store_transaction_id' => $txn,
            'starts_at' => $start,
        ]);
        $period->fill([
            'app_user_id' => $user->id,
            'revenuecat_customer_id' => $customerId,
            'product_id' => $productId,
            'plan_type' => $this->revenueCat->planTypeForProduct($productId),
            'period_type' => 'paused',
            'ends_at' => $end,
            'paid_months' => 0,
            'environment' => strtolower((string) ($event['environment'] ?? 'production')),
        ]);
        if (! $period->exists) {
            $period->source = 'webhook';
            $period->store_transaction_id = $txn;
            $period->starts_at = $start;
        }
        $period->save();

        return $end;
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     * @return array{periods: list<array<string, mixed>>, flag: ?string, authoritative: bool}
     */
    private function buildPeriodsFromSubscriptions(array $subscriptions): array
    {
        $periods = [];
        $flag = null;
        $authoritative = false;

        foreach ($subscriptions as $subscription) {
            $subscriptionId = trim((string) ($subscription['id'] ?? ''));
            $transactions = $subscriptionId !== '' ? $this->revenueCat->subscriptionTransactions($subscriptionId) : null;
            if (is_array($transactions) && $transactions !== []) {
                $authoritative = true;
                foreach ($transactions as $transaction) {
                    $period = $this->periodFromTransaction($transaction, $subscription);
                    if ($period !== null) {
                        $periods[] = $period;
                    }
                }

                continue;
            }

            $synthesized = $this->synthesizePeriods($subscription);
            $periods = array_merge($periods, $synthesized['periods']);
            $flag = $this->preferFlag($flag, $synthesized['flag']);
        }

        if ($subscriptions !== [] && $periods === []) {
            $flag = $this->preferFlag($flag, 'no_usable_dates');
        }

        if (! $authoritative) {
            $paid = 0;
            foreach ($periods as $period) {
                $paid += (int) ($period['paid_months'] ?? 0);
            }
            foreach ($subscriptions as $subscription) {
                $amount = $this->revenueAmount($subscription);
                if ($amount !== null && $amount <= 0.0 && $paid > 0) {
                    $flag = $this->preferFlag($flag, 'revenue_conflict');
                }
            }
        }

        return [
            'periods' => $periods,
            'flag' => $flag,
            'authoritative' => $authoritative,
        ];
    }

    /**
     * @param  array<string, mixed>  $transaction
     * @param  array<string, mixed>  $subscription
     * @return array<string, mixed>|null
     */
    private function periodFromTransaction(array $transaction, array $subscription): ?array
    {
        $start = $this->revenueCat->carbonFromRevenueCatTime(
            $transaction['purchased_at'] ?? $transaction['starts_at'] ?? $transaction['purchased_at_ms'] ?? null
        );
        if ($start === null) {
            return null;
        }
        $end = $this->revenueCat->carbonFromRevenueCatTime(
            $transaction['expires_at'] ?? $transaction['ends_at'] ?? $transaction['expiration_at_ms'] ?? null
        );
        $productId = trim((string) ($transaction['product_id'] ?? $subscription['product_id'] ?? 'unknown'));
        if ($productId === '') {
            $productId = 'unknown';
        }
        $periodType = $this->mapPeriodType((string) ($transaction['period_type'] ?? $subscription['period_type'] ?? 'normal'));
        $plan = $this->revenueCat->planTypeForProduct($productId, (string) ($transaction['period_type'] ?? ''));
        $txn = trim((string) ($transaction['store_transaction_id'] ?? $transaction['id'] ?? $transaction['transaction_id'] ?? ''));
        if ($txn === '') {
            $txn = $this->synthId($productId, $start);
        }

        return $this->periodArray(
            trim((string) ($subscription['customer_id'] ?? '')),
            trim((string) ($subscription['id'] ?? '')) ?: null,
            $txn,
            $productId,
            $plan,
            $periodType,
            $start,
            $end,
            $this->paidMonths($periodType, $plan),
            strtolower((string) ($subscription['environment'] ?? 'production')),
        );
    }

    /**
     * @param  array<string, mixed>  $subscription
     * @return array{periods: list<array<string, mixed>>, flag: ?string}
     */
    private function synthesizePeriods(array $subscription): array
    {
        $status = strtolower(trim((string) ($subscription['status'] ?? '')));
        $rawPeriod = trim((string) ($subscription['period_type'] ?? ''));
        $flag = ($status === '' && $rawPeriod === '') ? 'trial_unknown' : null;

        $start = $this->revenueCat->carbonFromRevenueCatTime($subscription['starts_at'] ?? $subscription['purchased_at'] ?? null);
        $currentStart = $this->revenueCat->carbonFromRevenueCatTime($subscription['current_period_starts_at'] ?? null) ?? $start;
        $currentEnd = $this->revenueCat->carbonFromRevenueCatTime(
            $subscription['current_period_ends_at'] ?? $subscription['expires_at'] ?? $subscription['expiration_at'] ?? null
        );
        if ($start === null || $currentStart === null) {
            return ['periods' => [], 'flag' => 'no_usable_dates'];
        }

        $productId = trim((string) ($subscription['product_id'] ?? ''));
        if ($productId === '' && is_array($subscription['product'] ?? null)) {
            $productId = trim((string) ($subscription['product']['id'] ?? ''));
        }
        if ($productId === '') {
            $productId = 'unknown';
        }

        $plan = $this->revenueCat->planTypeForProduct($productId, $rawPeriod);
        $environment = strtolower((string) ($subscription['environment'] ?? 'production'));
        $subscriptionId = trim((string) ($subscription['id'] ?? '')) ?: null;
        $customerId = trim((string) ($subscription['customer_id'] ?? ''));
        $currentType = ($status === 'trialing' || strtolower($rawPeriod) === 'trial') ? 'trial' : 'normal';
        $periods = [];

        if ($currentStart->gt($start)) {
            $cursor = $start->copy();
            $guard = 0;
            $limit = $plan === 'annual' ? 40 : 360;
            while ($cursor->lt($currentStart) && $guard < $limit) {
                $next = $plan === 'annual' ? $cursor->copy()->addYear() : $cursor->copy()->addMonth();
                if ($next->gt($currentStart)) {
                    $next = $currentStart->copy();
                }
                if ($next->lte($cursor)) {
                    break;
                }
                $periods[] = $this->periodArray(
                    $customerId,
                    $subscriptionId,
                    $this->synthId($productId, $cursor),
                    $productId,
                    $plan,
                    'normal',
                    $cursor->copy(),
                    $next->copy(),
                    $plan === 'annual' ? 12 : 1,
                    $environment,
                );
                $cursor = $next->copy();
                $guard++;
            }
        }

        $periods[] = $this->periodArray(
            $customerId,
            $subscriptionId,
            $this->synthId($productId, $currentStart),
            $productId,
            $plan,
            $currentType,
            $currentStart->copy(),
            $currentEnd,
            $this->paidMonths($currentType, $plan),
            $environment,
        );

        return ['periods' => $periods, 'flag' => $flag];
    }

    /**
     * @param  list<array<string, mixed>>  $periods
     * @return array<string, mixed>|null
     */
    private function persistApiPeriods(AppUser $user, array $periods, string $source, bool $authoritative): ?array
    {
        $customerId = (string) ($user->revenuecat_id ?: '');
        if ($authoritative) {
            $transactions = array_values(array_filter(array_map(
                fn (array $period) => $period['store_transaction_id'] ?? null,
                $periods
            )));
            if ($transactions !== []) {
                SubscriptionPeriod::query()
                    ->where('app_user_id', $user->id)
                    ->whereIn('source', ['api_backfill', 'reconcile'])
                    ->whereNotIn('store_transaction_id', $transactions)
                    ->delete();
            }
        }

        $latestNew = null;
        foreach ($periods as $row) {
            $rowCustomer = ($row['revenuecat_customer_id'] ?? '') !== '' ? $row['revenuecat_customer_id'] : $customerId;
            /** @var CarbonInterface $start */
            $start = $row['starts_at'];
            $period = $this->findPeriod($rowCustomer, $row['store_transaction_id'], $row['product_id'], $start);
            $isNew = $period === null;
            if ($period === null) {
                $period = new SubscriptionPeriod([
                    'app_user_id' => $user->id,
                    'source' => $source,
                    'store_transaction_id' => $row['store_transaction_id'],
                    'starts_at' => $start,
                ]);
            } elseif (str_starts_with((string) $period->store_transaction_id, 'synth:')) {
                $period->store_transaction_id = $row['store_transaction_id'];
            }

            $period->fill([
                'app_user_id' => $user->id,
                'revenuecat_customer_id' => $rowCustomer,
                'rc_subscription_id' => $row['rc_subscription_id'],
                'product_id' => $row['product_id'],
                'plan_type' => $row['plan_type'],
                'period_type' => $row['period_type'],
                'ends_at' => $row['ends_at'],
                'paid_months' => $row['paid_months'],
                'environment' => $row['environment'],
            ]);
            $period->save();

            if ($isNew && (int) $row['paid_months'] > 0 && ($latestNew === null || $start->gt($latestNew['starts_at']))) {
                $latestNew = [
                    'starts_at' => $period->starts_at,
                    'is_new_paid' => true,
                    'plan_type' => $period->plan_type,
                    'period_start_iso' => SubscriptionEventPayload::iso($period->starts_at),
                ];
            }
        }

        if ($latestNew === null) {
            return null;
        }

        $later = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->where('paid_months', '>', 0)
            ->where('starts_at', '>', $latestNew['starts_at'])
            ->exists();
        if ($later) {
            return null;
        }

        $previous = SubscriptionPeriod::query()
            ->where('app_user_id', $user->id)
            ->whereNull('refunded_at')
            ->where('paid_months', '>', 0)
            ->where('starts_at', '<', $latestNew['starts_at'])
            ->orderByDesc('starts_at')
            ->first();
        $gapDays = (int) config('subscription_events.streak_gap_days', 3);
        $latestNew['streak_reset'] = $previous !== null
            && $previous->ends_at !== null
            && $latestNew['starts_at']->gt($previous->ends_at->copy()->addDays($gapDays));
        $latestNew['plan_changed'] = $previous !== null && $previous->plan_type !== $latestNew['plan_type'];
        $latestNew['previous_plan'] = $latestNew['plan_changed'] ? $previous->plan_type : null;

        return $latestNew;
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function overlayApiSignals(AppUser $user, array &$signals): void
    {
        try {
            $customerId = trim((string) ($user->revenuecat_id ?: ''));
            if ($customerId === '') {
                return;
            }
            $customer = $this->revenueCat->customerById($customerId);
            if ($customer === null) {
                return;
            }
            $best = $this->revenueCat->bestSubscriptionForCustomer($customer);
            if ($best === null) {
                return;
            }
            $fromApi = $this->signalsFromSubscription($best, (string) ($customer['id'] ?? $customerId));
            foreach (['status', 'will_renew', 'plan_type', 'product_id', 'store', 'environment'] as $key) {
                if (array_key_exists($key, $fromApi) && $fromApi[$key] !== null) {
                    $signals[$key] = $fromApi[$key];
                }
            }
        } catch (\Throwable) {
            // The webhook payload remains the fallback when RevenueCat cannot be read.
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     * @return array<string, mixed>
     */
    private function signalsFromSubscription(array $subscription, string $customerId): array
    {
        $productId = trim((string) ($subscription['product_id'] ?? ''));
        if ($productId === '' && is_array($subscription['product'] ?? null)) {
            $productId = trim((string) ($subscription['product']['id'] ?? ''));
        }
        $status = $this->mapStatus((string) ($subscription['status'] ?? ''));
        $willRenew = $this->mapWillRenew($subscription['auto_renewal_status'] ?? $subscription['will_renew'] ?? null);
        $signals = [
            'revenuecat_customer_id' => $customerId,
            'plan_type' => $productId !== '' ? $this->revenueCat->planTypeForProduct($productId, (string) ($subscription['period_type'] ?? '')) : null,
            'product_id' => $productId !== '' ? $productId : null,
            'store' => trim((string) ($subscription['store'] ?? '')) ?: null,
            'environment' => strtolower(trim((string) ($subscription['environment'] ?? ''))) ?: null,
            'current_period_start_at' => $this->revenueCat->carbonFromRevenueCatTime($subscription['current_period_starts_at'] ?? $subscription['starts_at'] ?? null),
            'current_period_end_at' => $this->revenueCat->carbonFromRevenueCatTime($subscription['current_period_ends_at'] ?? $subscription['expires_at'] ?? null),
        ];
        if ($status !== null) {
            $signals['status'] = $status;
        }
        if ($willRenew !== null) {
            $signals['will_renew'] = $willRenew;
        }
        if ($status === 'expired') {
            $signals['expired_at'] = $signals['current_period_end_at'] ?? now();
        }

        return $signals;
    }

    private function findPeriod(string $customerId, string $transactionId, string $productId, CarbonInterface $start): ?SubscriptionPeriod
    {
        $byTransaction = SubscriptionPeriod::query()
            ->where('revenuecat_customer_id', $customerId)
            ->where('store_transaction_id', $transactionId)
            ->first();
        if ($byTransaction !== null) {
            return $byTransaction;
        }

        return SubscriptionPeriod::query()
            ->where('revenuecat_customer_id', $customerId)
            ->where('product_id', $productId)
            ->whereBetween('starts_at', [$start->copy()->subDay(), $start->copy()->addDay()])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function findUser(array $event): ?AppUser
    {
        $candidates = [];
        foreach (['app_user_id', 'original_app_user_id'] as $key) {
            $value = trim((string) ($event[$key] ?? ''));
            if ($value !== '') {
                $candidates[] = $value;
            }
        }
        $aliases = $event['aliases'] ?? [];
        if (is_array($aliases)) {
            foreach ($aliases as $alias) {
                $alias = trim((string) $alias);
                if ($alias !== '') {
                    $candidates[] = $alias;
                }
            }
        }

        foreach (array_values(array_unique($candidates)) as $id) {
            $user = AppUser::query()->where('revenuecat_id', $id)->first();
            if ($user !== null) {
                return $user;
            }
        }
        foreach (array_values(array_unique($candidates)) as $id) {
            $user = AppUser::query()->where('user_id', $id)->first();
            if ($user !== null) {
                return $user;
            }
        }

        return null;
    }

    private function mirrorUser(AppUser $user, SubscriberSubscription $subscription): void
    {
        $tags = is_array($user->tags) ? $user->tags : [];
        $tags['subscription_status'] = (string) $subscription->status;
        $tags['is_subscriber'] = $subscription->hasAccess() ? 'true' : 'false';
        $tags['will_renew'] = $subscription->will_renew ? 'true' : 'false';
        if ($subscription->needs_reconciliation) {
            unset($tags['subscription_months']);
            $tags['subscription_needs_reconciliation'] = 'true';
        } elseif ($subscription->subscription_length_months !== null) {
            $tags['subscription_months'] = (string) $subscription->subscription_length_months;
            unset($tags['subscription_needs_reconciliation']);
        }
        if ($subscription->original_start_at !== null) {
            $tags['subscription_tenure_started_at'] = SubscriptionEventPayload::iso($subscription->original_start_at);
        }
        if ($subscription->product_id) {
            $tags['product_id'] = $subscription->product_id;
        }
        if ($subscription->current_period_end_at !== null) {
            $tags['expiration_date'] = SubscriptionEventPayload::iso($subscription->current_period_end_at);
        }

        $user->tags = $tags;
        $user->is_subscriber = $subscription->hasAccess();
        $user->save();
    }

    private function deriveStatus(?SubscriptionPeriod $current): string
    {
        if ($current === null) {
            return 'expired';
        }
        if ($current->period_type === 'trial' && ($current->ends_at === null || $current->ends_at->isFuture())) {
            return 'trialing';
        }
        if ($current->period_type === 'paused') {
            return 'paused';
        }
        if ($current->ends_at === null || $current->ends_at->isFuture()) {
            return 'active';
        }

        return 'expired';
    }

    private function mapStatus(string $status): ?string
    {
        return match (strtolower(trim($status))) {
            'active' => 'active',
            'trialing', 'trial' => 'trialing',
            'in_grace_period', 'grace_period', 'grace' => 'grace',
            'in_billing_retry', 'billing_retry' => 'billing_retry',
            'paused' => 'paused',
            'expired', 'inactive' => 'expired',
            '' => null,
            default => strtolower(trim($status)),
        };
    }

    private function mapWillRenew(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['will_renew', 'true', '1', 'yes'], true)) {
            return true;
        }
        if (in_array($normalized, ['will_not_renew', 'false', '0', 'no', 'cancelled', 'canceled'], true)) {
            return false;
        }

        return null;
    }

    private function mapPeriodType(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'trial' => 'trial',
            'intro' => 'intro',
            'paused' => 'paused',
            default => 'normal',
        };
    }

    private function paidMonths(string $periodType, string $plan): int
    {
        if (in_array($periodType, ['trial', 'paused'], true)) {
            return 0;
        }

        return $plan === 'annual' ? 12 : 1;
    }

    private function wholeMonthsBetween(CarbonInterface $start, CarbonInterface $end): int
    {
        $cursor = $start->copy();
        $months = 0;
        while ($cursor->copy()->addMonth()->lte($end) && $months < 36) {
            $cursor->addMonth();
            $months++;
        }

        return $months;
    }

    /**
     * @return array<string, mixed>
     */
    private function periodArray(
        string $customerId,
        ?string $rcSubscriptionId,
        string $transactionId,
        string $productId,
        string $plan,
        string $periodType,
        CarbonInterface $start,
        ?CarbonInterface $end,
        int $paid,
        string $environment,
    ): array {
        return [
            'revenuecat_customer_id' => $customerId,
            'rc_subscription_id' => $rcSubscriptionId,
            'store_transaction_id' => $transactionId,
            'product_id' => $productId,
            'plan_type' => $plan,
            'period_type' => $periodType,
            'starts_at' => $start,
            'ends_at' => $end,
            'paid_months' => $paid,
            'environment' => $environment,
        ];
    }

    private function synthId(string $productId, CarbonInterface $start): string
    {
        return 'synth:'.$productId.':'.$start->copy()->utc()->format('YmdHis');
    }

    private function revenueAmount(array $subscription): ?float
    {
        $value = $subscription['total_revenue_in_usd'] ?? null;
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['gross'] ?? $value['value'] ?? null;
        }
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    private function preferFlag(?string $current, ?string $candidate): ?string
    {
        $rank = [
            'no_usable_dates' => 3,
            'trial_unknown' => 2,
            'revenue_conflict' => 1,
        ];
        if ($candidate === null) {
            return $current;
        }
        if ($current === null || ($rank[$candidate] ?? 0) > ($rank[$current] ?? 0)) {
            return $candidate;
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function storeFromEvent(array $event): ?string
    {
        $store = trim((string) ($event['store'] ?? ''));

        return $store !== '' ? $store : null;
    }

    private function customerKey(AppUser $user, SubscriberSubscription $subscription): string
    {
        $key = trim((string) ($subscription->revenuecat_customer_id ?: $user->revenuecat_id ?: $user->user_id));

        return $key !== '' ? $key : 'user-'.$user->id;
    }

    private function emailFor(AppUser $user): ?string
    {
        $tags = is_array($user->tags) ? $user->tags : [];
        $email = strtolower(trim((string) ($tags['bs_email'] ?? $tags['email'] ?? '')));

        return $email !== '' ? $email : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function resultRow(
        string $status,
        AppUser $user,
        ?string $email,
        ?string $revenuecatId = null,
        ?int $months = null,
        ?CarbonInterface $started = null,
        ?string $error = null,
        bool $flagged = false,
        ?string $reason = null,
    ): array {
        return [
            'status' => $status,
            'user_id' => $user->user_id,
            'email' => $email,
            'revenuecat_id' => $revenuecatId,
            'subscription_months' => $months,
            'subscription_started' => $started?->timezone(config('app.timezone'))->format('j M Y'),
            'error' => $error,
            'flagged' => $flagged,
            'reconciliation_reason' => $reason,
        ];
    }
}
