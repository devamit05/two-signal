<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\SubscriptionOutboundEvent;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-28T10:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_delivery_signs_the_body_and_retries_a_failed_post(): void
    {
        config([
            'subscription_events.enabled' => true,
            'subscription_events.endpoint' => 'https://events.test/hook',
            'subscription_events.secret' => 'topsecret',
            'subscription_events.timeout' => 5,
            'subscription_events.max_attempts' => 30,
        ]);
        $event = $this->pendingEvent();

        Http::preventStrayRequests();
        Http::fake([
            'https://events.test/hook' => Http::sequence()
                ->push(['ok' => false], 500)
                ->push(['ok' => true], 200),
        ]);

        $this->artisan('subscriptions:deliver-events')->assertSuccessful();
        $event->refresh();
        $this->assertSame('pending', $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame(500, $event->last_response_status);
        $this->assertTrue($event->next_attempt_at->equalTo(Carbon::parse('2026-10-28T10:01:00Z')));

        Carbon::setTestNow(Carbon::parse('2026-10-28T10:00:30Z'));
        $this->artisan('subscriptions:deliver-events')->assertSuccessful();
        $this->assertSame('pending', $event->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-10-28T10:02:00Z'));
        $this->artisan('subscriptions:deliver-events')->assertSuccessful();

        $event->refresh();
        $this->assertSame('delivered', $event->status);
        $this->assertNotNull($event->delivered_at);
        Http::assertSent(function ($request) use ($event) {
            $timestamp = $request->header('X-TwoSignal-Timestamp')[0] ?? '';
            $signature = $request->header('X-TwoSignal-Signature')[0] ?? '';
            $expected = 'v1='.hash_hmac('sha256', $timestamp.'.'.$request->body(), 'topsecret');

            return $request->url() === 'https://events.test/hook'
                && $signature === $expected
                && ($request->header('X-TwoSignal-Event-Id')[0] ?? '') === $event->event_id
                && str_contains($request->body(), 'subscription_started');
        });
    }

    public function test_failed_events_can_be_retried_and_a_missing_endpoint_keeps_them_pending(): void
    {
        $event = $this->pendingEvent();
        $event->forceFill([
            'status' => 'failed',
            'attempts' => 30,
            'last_error' => 'HTTP 500',
            'next_attempt_at' => null,
        ])->save();

        config([
            'subscription_events.enabled' => true,
            'subscription_events.endpoint' => 'https://events.test/hook',
            'subscription_events.secret' => 'topsecret',
            'subscription_events.max_attempts' => 30,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://events.test/hook' => Http::response(['ok' => true], 200),
        ]);

        $this->artisan('subscriptions:deliver-events', ['--retry-failed' => true])->assertSuccessful();
        $this->assertSame('delivered', $event->fresh()->status);

        $waiting = $this->pendingEvent('evt-waiting');
        config([
            'subscription_events.enabled' => false,
            'subscription_events.endpoint' => '',
            'subscription_events.secret' => '',
        ]);
        $this->artisan('subscriptions:deliver-events')->assertSuccessful();
        $waiting->refresh();
        $this->assertSame('pending', $waiting->status);
        $this->assertSame(0, $waiting->attempts);
    }

    public function test_non_https_endpoints_are_rejected_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');
        config([
            'subscription_events.enabled' => true,
            'subscription_events.endpoint' => 'http://events.test/hook',
            'subscription_events.secret' => 'topsecret',
        ]);
        $event = $this->pendingEvent();

        $this->artisan('subscriptions:deliver-events')->assertSuccessful();

        $event->refresh();
        $this->assertSame('failed', $event->status);
        $this->assertSame('endpoint must be https', $event->last_error);
    }

    private function pendingEvent(string $eventId = '11111111-1111-1111-1111-111111111111'): SubscriptionOutboundEvent
    {
        $user = AppUser::query()->firstOrCreate(
            ['user_id' => 'firebase-1'],
            ['revenuecat_id' => 'firebase-1', 'is_subscriber' => true]
        );

        return SubscriptionOutboundEvent::query()->create([
            'event_id' => $eventId === '11111111-1111-1111-1111-111111111111' ? $eventId : (string) Str::uuid(),
            'dedupe_key' => 'started:'.$eventId,
            'event_type' => 'subscription_started',
            'app_user_id' => $user->id,
            'payload' => [
                'event_id' => $eventId,
                'event_type' => 'subscription_started',
                'timestamp' => '2026-10-28T10:00:00Z',
                'user_id' => 'firebase-1',
                'revenuecat_customer_id' => 'firebase-1',
                'subscription' => [
                    'type' => 'monthly',
                    'status' => 'active',
                    'will_renew' => true,
                    'total_paid_months' => 1,
                    'consecutive_months' => 1,
                    'next_subscription_month' => 2,
                ],
            ],
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => now(),
        ]);
    }
}
