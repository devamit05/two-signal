<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\RevenueCatWebhookEvent;
use App\Models\SubscriberSubscription;
use App\Models\SubscriptionOutboundEvent;
use App\Models\SubscriptionPeriod;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'revenuecat.webhook_auth' => 'whsec_test',
            'revenuecat.enabled' => false,
            'revenuecat.api_key' => '',
            'revenuecat.project_id' => '',
            'subscription_events.enabled' => false,
            'subscription_events.endpoint' => '',
            'subscription_events.secret' => '',
            'subscription_events.include_sandbox' => false,
            'subscription_events.ending_soon_days' => 5,
            'subscription_events.streak_gap_days' => 3,
            'subscription_events.retention_months' => 12,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-10-28T10:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_webhook_auth_rejects_a_missing_or_wrong_secret(): void
    {
        config(['revenuecat.webhook_auth' => '']);
        $this->postJson('/api/revenuecat/webhook', ['event' => ['id' => 'evt-1']], [
            'Authorization' => 'whsec_test',
        ])->assertStatus(503);

        config(['revenuecat.webhook_auth' => 'whsec_test']);
        $this->postJson('/api/revenuecat/webhook', ['event' => ['id' => 'evt-1']], [
            'Authorization' => 'nope',
        ])->assertStatus(401);
    }

    public function test_new_monthly_subscriber_starts_one_subscription_record(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-start',
            'transaction_id' => 'txn-start',
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('monthly', $subscription->plan_type);
        $this->assertSame('active', $subscription->status);
        $this->assertTrue($subscription->will_renew);
        $this->assertFalse($subscription->is_trial);
        $this->assertSame(1, $subscription->total_paid_months);
        $this->assertSame(1, $subscription->consecutive_months);
        $this->assertSame(1, $subscription->subscription_length_months);
        $this->assertSame('INITIAL_PURCHASE', $subscription->last_event_type);
        $this->assertSame(['subscription_started'], $this->eventTypes());
        $this->assertSame(2, $this->onlyOutbound()->payload['subscription']['next_subscription_month']);
        $this->assertSame('firebase-1', $this->onlyOutbound()->payload['user_id']);
    }

    public function test_new_annual_subscriber_counts_twelve_paid_months(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-annual',
            'transaction_id' => 'txn-annual',
            'product_id' => 'bricksearch_annual',
            'expiration_at_ms' => $this->ms('2027-10-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('annual', $subscription->plan_type);
        $this->assertSame(12, $subscription->subscription_length_months);
        $this->assertSame(12, $subscription->consecutive_months);
        $this->assertSame(['subscription_started'], $this->eventTypes());
    }

    public function test_monthly_renewal_updates_the_same_record(): void
    {
        $this->user();
        $this->postEvent($this->event(['id' => 'evt-1', 'transaction_id' => 'txn-1']));
        $this->postEvent($this->event([
            'id' => 'evt-2',
            'type' => 'RENEWAL',
            'transaction_id' => 'txn-2',
            'purchased_at_ms' => $this->ms('2026-11-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-12-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-11-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame(2, $subscription->total_paid_months);
        $this->assertSame(2, $subscription->consecutive_months);
        $this->assertSame(2, $subscription->subscription_length_months);
        $this->assertSame('RENEWAL', $subscription->last_event_type);
        $this->assertSame(['subscription_started', 'subscription_renewed'], $this->eventTypes());
    }

    public function test_cancellation_keeps_access_and_still_emits_the_five_day_reminder(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-start',
            'transaction_id' => 'txn-start',
            'expiration_at_ms' => $this->ms('2026-11-01T10:00:00Z'),
        ]));
        $this->postEvent($this->event([
            'id' => 'evt-cancel',
            'type' => 'CANCELLATION',
            'cancel_reason' => 'UNSUBSCRIBE',
            'transaction_id' => 'txn-start',
            'expiration_at_ms' => $this->ms('2026-11-01T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-10-28T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('active', $subscription->status);
        $this->assertFalse($subscription->will_renew);
        $this->assertTrue($subscription->appUser->is_subscriber);

        $this->artisan('subscriptions:scan-ending-soon')->assertSuccessful();

        $this->assertContains('subscription_cancelled', $this->eventTypes());
        $endingSoon = SubscriptionOutboundEvent::query()->where('event_type', 'subscription_ending_soon')->first();
        $this->assertNotNull($endingSoon);
        $this->assertFalse($endingSoon->payload['subscription']['will_renew']);
        $this->assertSame('active', $endingSoon->payload['subscription']['status']);
        $this->assertSame(1, SubscriptionOutboundEvent::query()->where('event_type', 'subscription_ending_soon')->count());

        $this->artisan('subscriptions:scan-ending-soon')->assertSuccessful();
        $this->assertSame(1, SubscriptionOutboundEvent::query()->where('event_type', 'subscription_ending_soon')->count());
    }

    public function test_expiration_marks_the_subscriber_expired(): void
    {
        $this->user();
        $this->postEvent($this->event(['id' => 'evt-start', 'transaction_id' => 'txn-start']));
        $this->postEvent($this->event([
            'id' => 'evt-expired',
            'type' => 'EXPIRATION',
            'expiration_at_ms' => $this->ms('2026-11-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-11-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('expired', $subscription->status);
        $this->assertFalse($subscription->will_renew);
        $this->assertNotNull($subscription->expired_at);
        $this->assertSame(1, $subscription->subscription_length_months);
        $this->assertFalse($subscription->appUser->is_subscriber);
        $this->assertContains('subscription_expired', $this->eventTypes());
    }

    public function test_resubscribe_after_a_gap_keeps_total_paid_months_and_resets_the_streak(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-start',
            'transaction_id' => 'txn-1',
            'purchased_at_ms' => $this->ms('2026-01-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-02-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-01-02T10:00:00Z'),
        ]));
        $this->postEvent($this->event([
            'id' => 'evt-expired',
            'type' => 'EXPIRATION',
            'expiration_at_ms' => $this->ms('2026-02-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-02-02T10:00:00Z'),
        ]));
        $this->postEvent($this->event([
            'id' => 'evt-return',
            'type' => 'RENEWAL',
            'transaction_id' => 'txn-2',
            'purchased_at_ms' => $this->ms('2026-06-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-07-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-06-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(2, $subscription->total_paid_months);
        $this->assertSame(1, $subscription->consecutive_months);
        $this->assertSame('2026-01-02', $subscription->original_start_at->utc()->toDateString());
        $this->assertNull($subscription->expired_at);
        $this->assertContains('subscription_reactivated', $this->eventTypes());
        $this->assertNotContains('subscription_started', array_slice($this->eventTypes(), 1));
    }

    public function test_trial_conversion_emits_started_only_when_the_paid_period_begins(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-trial',
            'transaction_id' => 'txn-trial',
            'period_type' => 'TRIAL',
            'purchased_at_ms' => $this->ms('2026-10-20T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-10-27T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-10-20T10:00:00Z'),
        ]));

        $this->assertSame(0, SubscriptionOutboundEvent::query()->count());
        $this->assertTrue($this->onlySubscription()->is_trial);
        $this->assertSame(0, $this->onlySubscription()->total_paid_months);

        $this->postEvent($this->event([
            'id' => 'evt-convert',
            'type' => 'RENEWAL',
            'transaction_id' => 'txn-paid',
            'period_type' => 'NORMAL',
            'is_trial_conversion' => true,
            'purchased_at_ms' => $this->ms('2026-10-27T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-11-27T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-10-27T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertFalse($subscription->is_trial);
        $this->assertSame(1, $subscription->subscription_length_months);
        $this->assertSame(['subscription_started'], $this->eventTypes());
    }

    public function test_plan_change_emits_plan_changed_and_counts_both_plans(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-monthly',
            'transaction_id' => 'txn-monthly',
            'purchased_at_ms' => $this->ms('2026-09-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-10-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-09-02T10:00:00Z'),
        ]));
        $this->postEvent($this->event([
            'id' => 'evt-annual',
            'type' => 'RENEWAL',
            'transaction_id' => 'txn-annual',
            'product_id' => 'bricksearch_annual',
            'purchased_at_ms' => $this->ms('2026-10-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2027-10-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-10-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame('annual', $subscription->plan_type);
        $this->assertSame(13, $subscription->total_paid_months);
        $this->assertSame(13, $subscription->consecutive_months);
        $changed = SubscriptionOutboundEvent::query()->where('event_type', 'subscription_plan_changed')->first();
        $this->assertNotNull($changed);
        $this->assertSame('monthly', $changed->payload['subscription']['previous_plan_type']);
        $this->assertContains('subscription_renewed', $this->eventTypes());
    }

    public function test_duplicate_and_out_of_order_events_update_one_subscription_row(): void
    {
        $this->user();
        $renewal = $this->event([
            'id' => 'evt-renewal',
            'type' => 'RENEWAL',
            'transaction_id' => 'txn-feb',
            'purchased_at_ms' => $this->ms('2026-02-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-03-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-02-02T10:00:00Z'),
        ]);
        $this->postEvent($renewal);
        $this->postEvent($renewal);
        $this->postEvent(array_merge($renewal, ['id' => 'evt-renewal-duplicate']));

        $this->assertSame(1, SubscriberSubscription::query()->count());
        $this->assertSame(1, SubscriptionPeriod::query()->count());
        $this->assertSame(['subscription_started'], $this->eventTypes());

        $this->postEvent($this->event([
            'id' => 'evt-initial-late',
            'type' => 'INITIAL_PURCHASE',
            'transaction_id' => 'txn-jan',
            'purchased_at_ms' => $this->ms('2026-01-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-02-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-01-02T10:00:00Z'),
        ]));

        $subscription = $this->onlySubscription();
        $this->assertSame(2, SubscriptionPeriod::query()->count());
        $this->assertSame(2, $subscription->total_paid_months);
        $this->assertSame(2, $subscription->consecutive_months);
        $this->assertSame('2026-01-02', $subscription->original_start_at->utc()->toDateString());
        $this->assertSame('RENEWAL', $subscription->last_event_type);
        $this->assertSame(['subscription_started'], $this->eventTypes());
    }

    public function test_unmatched_webhook_does_not_create_a_user_and_applies_after_import(): void
    {
        $this->postEvent($this->event(['id' => 'evt-missing', 'app_user_id' => 'firebase-later']));

        $this->assertSame(0, AppUser::query()->count());
        $stored = RevenueCatWebhookEvent::query()->first();
        $this->assertNotNull($stored);
        $this->assertNull($stored->processed_at);
        $this->assertSame('unmatched', $stored->last_error);

        $this->user('firebase-later');
        $this->artisan('revenuecat:process-webhook-events')->assertSuccessful();

        $this->assertSame(1, SubscriberSubscription::query()->count());
        $this->assertNotNull($stored->fresh()->processed_at);
        $this->assertSame(['subscription_started'], $this->eventTypes());
    }

    public function test_sandbox_events_are_stored_and_ignored(): void
    {
        $this->user();
        $this->postEvent($this->event([
            'id' => 'evt-sandbox',
            'environment' => 'SANDBOX',
        ]));

        $this->assertSame(0, SubscriberSubscription::query()->count());
        $this->assertSame('ignored_sandbox', RevenueCatWebhookEvent::query()->first()->last_error);
        $this->assertNotNull(RevenueCatWebhookEvent::query()->first()->processed_at);
    }

    public function test_retention_elapsed_fires_after_twelve_expired_months(): void
    {
        $user = $this->user();
        $user->subscription()->create([
            'user_id' => $user->user_id,
            'revenuecat_customer_id' => $user->revenuecat_id,
            'plan_type' => 'monthly',
            'status' => 'expired',
            'will_renew' => false,
            'is_trial' => false,
            'expired_at' => Carbon::parse('2025-10-01T10:00:00Z'),
            'total_paid_months' => 4,
            'consecutive_months' => 4,
            'subscription_length_months' => 4,
        ]);

        $this->artisan('subscriptions:reconcile')->assertSuccessful();
        $this->assertSame(['subscription_retention_elapsed'], $this->eventTypes());

        SubscriptionOutboundEvent::query()->delete();
        $user->subscription()->update(['expired_at' => Carbon::parse('2026-01-01T10:00:00Z')]);
        $this->artisan('subscriptions:reconcile')->assertSuccessful();
        $this->assertSame([], $this->eventTypes());
    }

    private function user(string $id = 'firebase-1'): AppUser
    {
        return AppUser::query()->create([
            'user_id' => $id,
            'revenuecat_id' => $id,
            'is_subscriber' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function event(array $overrides = []): array
    {
        return array_merge([
            'id' => 'evt-'.Str::uuid(),
            'type' => 'INITIAL_PURCHASE',
            'app_user_id' => 'firebase-1',
            'product_id' => 'bricksearch_monthly',
            'period_type' => 'NORMAL',
            'environment' => 'PRODUCTION',
            'store' => 'APP_STORE',
            'transaction_id' => 'txn-'.Str::uuid(),
            'purchased_at_ms' => $this->ms('2026-10-02T10:00:00Z'),
            'expiration_at_ms' => $this->ms('2026-11-02T10:00:00Z'),
            'event_timestamp_ms' => $this->ms('2026-10-02T10:00:00Z'),
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function postEvent(array $event): static
    {
        $this->postJson('/api/revenuecat/webhook', [
            'api_version' => '1.0',
            'event' => $event,
        ], [
            'Authorization' => 'whsec_test',
        ])->assertOk();

        return $this;
    }

    private function onlySubscription(): SubscriberSubscription
    {
        $this->assertSame(1, SubscriberSubscription::query()->count());

        return SubscriberSubscription::query()->first();
    }

    private function onlyOutbound(): SubscriptionOutboundEvent
    {
        $this->assertSame(1, SubscriptionOutboundEvent::query()->count());

        return SubscriptionOutboundEvent::query()->first();
    }

    /**
     * @return list<string>
     */
    private function eventTypes(): array
    {
        return SubscriptionOutboundEvent::query()->orderBy('id')->pluck('event_type')->all();
    }

    private function ms(string $iso): int
    {
        return Carbon::parse($iso)->getTimestamp() * 1000;
    }
}
