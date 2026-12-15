<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\SubscriberSubscription;
use App\Models\SubscriptionOutboundEvent;
use App\Models\SubscriptionPeriod;
use App\Services\RevenueCatService;
use App\Services\SubscriptionHistoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionBackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj_test',
            'revenuecat.api_key' => 'sk_test',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
            'subscription_events.enabled' => false,
            'subscription_events.endpoint' => '',
            'subscription_events.secret' => '',
            'subscription_events.streak_gap_days' => 3,
            'subscription_events.ending_soon_days' => 5,
            'subscription_events.retention_months' => 12,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-03-15T10:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_backfill_is_idempotent_and_does_not_emit_events(): void
    {
        $this->user();
        $customer = $this->customer('2026-03-02T10:00:00Z', '2026-04-02T10:00:00Z', 9.99);
        $this->fakeCustomer($customer);

        $this->artisan('subscriptions:backfill', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, SubscriberSubscription::query()->count());

        $this->forgetRevenueCat();
        $this->artisan('subscriptions:backfill')->assertSuccessful();
        $this->forgetRevenueCat();
        $this->artisan('subscriptions:backfill')->assertSuccessful();

        $subscription = SubscriberSubscription::query()->first();
        $this->assertNotNull($subscription);
        $this->assertSame(1, SubscriberSubscription::query()->count());
        $this->assertSame(3, SubscriptionPeriod::query()->count());
        $this->assertSame(3, $subscription->subscription_length_months);
        $this->assertSame(3, $subscription->consecutive_months);
        $this->assertSame('monthly', $subscription->plan_type);
        $this->assertSame('2026-01-02', $subscription->original_start_at->utc()->toDateString());
        $this->assertFalse($subscription->needs_reconciliation);
        $this->assertSame('3', $subscription->appUser->tags['subscription_months']);
        $this->assertSame(0, SubscriptionOutboundEvent::query()->count());
    }

    public function test_backfill_flags_records_when_revenue_contradicts_synthesized_months(): void
    {
        $this->user();
        $customer = $this->customer('2026-03-02T10:00:00Z', '2026-04-02T10:00:00Z', 0);
        $this->fakeCustomer($customer);

        $this->artisan('subscriptions:backfill')->assertSuccessful();

        $subscription = SubscriberSubscription::query()->first();
        $this->assertNotNull($subscription);
        $this->assertTrue($subscription->needs_reconciliation);
        $this->assertSame('revenue_conflict', $subscription->reconciliation_reason);
        $this->assertNull($subscription->subscription_length_months);
        $this->assertNull($subscription->total_paid_months);
        $this->assertArrayNotHasKey('subscription_months', $subscription->appUser->tags ?? []);
    }

    public function test_reconcile_emits_one_event_for_a_missed_renewal(): void
    {
        $this->user();
        $customer = $this->customer('2026-03-02T10:00:00Z', '2026-04-02T10:00:00Z', 9.99);
        $this->fakeCustomer($customer);
        $this->artisan('subscriptions:backfill')->assertSuccessful();

        Carbon::setTestNow(Carbon::parse('2026-04-03T10:00:00Z'));
        $customer['subscriptions']['items'][0]['current_period_starts_at'] = '2026-04-02T10:00:00Z';
        $customer['subscriptions']['items'][0]['current_period_ends_at'] = '2026-05-02T10:00:00Z';
        $this->forgetRevenueCat();

        $this->artisan('subscriptions:reconcile')->assertSuccessful();
        $this->artisan('subscriptions:reconcile')->assertSuccessful();

        $this->assertSame(['subscription_renewed'], SubscriptionOutboundEvent::query()->orderBy('id')->pluck('event_type')->all());
        $this->assertSame(4, SubscriberSubscription::query()->first()->subscription_length_months);
        $this->assertSame(1, SubscriberSubscription::query()->count());
    }

    private function user(): AppUser
    {
        return AppUser::query()->create([
            'user_id' => 'firebase-1',
            'revenuecat_id' => 'firebase-1',
            'is_subscriber' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function customer(string $currentStart, string $currentEnd, float $revenue): array
    {
        return [
            'id' => 'firebase-1',
            'subscriptions' => [
                'items' => [[
                    'product_id' => 'bricksearch_monthly',
                    'status' => 'active',
                    'environment' => 'production',
                    'store' => 'app_store',
                    'gives_access' => true,
                    'auto_renewal_status' => 'will_renew',
                    'starts_at' => '2026-01-02T10:00:00Z',
                    'current_period_starts_at' => $currentStart,
                    'current_period_ends_at' => $currentEnd,
                    'total_revenue_in_usd' => ['amount' => $revenue, 'currency' => 'USD'],
                ]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function fakeCustomer(array &$customer): void
    {
        Http::preventStrayRequests();
        Http::fake(function () use (&$customer) {
            return Http::response($customer);
        });
    }

    private function forgetRevenueCat(): void
    {
        $this->app->forgetInstance(RevenueCatService::class);
        $this->app->forgetInstance(SubscriptionHistoryService::class);
    }
}
