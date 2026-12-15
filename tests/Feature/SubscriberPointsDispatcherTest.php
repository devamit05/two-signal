<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\PointsCreditEvent;
use App\Services\OneSignalService;
use App\Services\SubscriberPointsDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SubscriberPointsDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_cell_syncs_balance_and_sends_push(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => ['points' => '750'],
        ]);

        $event = PointsCreditEvent::query()->create([
            'user_id' => 'fb_alex',
            'points_added' => 50,
            'balance_after' => 800,
            'reason' => 'subscriber_reward',
            'notify_pending' => true,
        ]);

        $oneSignal = Mockery::mock(OneSignalService::class);
        $oneSignal->shouldReceive('isConfigured')->andReturn(true);
        $oneSignal->shouldReceive('updateUserTags')
            ->once()
            ->with('external_id', 'fb_alex', [
                'points' => '800',
                'last_subscriber_reward' => '50',
            ])
            ->andReturn([]);
        $oneSignal->shouldReceive('buildAudiencePush')
            ->once()
            ->andReturn(['headings' => ['en' => '50 Brick Points added']]);
        $oneSignal->shouldReceive('createNotification')
            ->once()
            ->andReturn(['id' => 'os-note-1']);

        $this->app->instance(OneSignalService::class, $oneSignal);

        $stats = $this->app->make(SubscriberPointsDispatcher::class)->dispatchPending();

        $this->assertSame(1, $stats['sent']);
        $this->assertSame(0, $stats['failed']);

        $event->refresh();
        $user->refresh();

        $this->assertFalse($event->notify_pending);
        $this->assertSame('os-note-1', $event->onesignal_notification_id);
        $this->assertSame('800', (string) $user->tags['points']);
        $this->assertNotNull($event->push_sent_at);
        $this->assertNotNull($event->balance_synced_at);
    }

    public function test_dry_run_leaves_the_pending_cell_set(): void
    {
        PointsCreditEvent::query()->create([
            'user_id' => 'fb_alex',
            'points_added' => 50,
            'reason' => 'subscriber_reward',
            'notify_pending' => true,
        ]);

        $oneSignal = Mockery::mock(OneSignalService::class);
        $oneSignal->shouldReceive('isConfigured')->never();
        $this->app->instance(OneSignalService::class, $oneSignal);

        $stats = $this->app->make(SubscriberPointsDispatcher::class)->dispatchPending(500, true);

        $this->assertSame(1, $stats['skipped']);
        $this->assertTrue(PointsCreditEvent::query()->first()->notify_pending);
    }
}
