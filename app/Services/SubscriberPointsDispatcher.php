<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\PointsCreditEvent;
use App\Models\PushDevice;
use App\Services\Fcm\FcmCampaignSender;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SubscriberPointsDispatcher
{
    public function __construct(protected OneSignalService $oneSignal) {}

    /**
     * @return array{processed: int, sent: int, failed: int, skipped: int}
     */
    public function dispatchPending(int $limit = 500, bool $dryRun = false): array
    {
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];

        $events = PointsCreditEvent::query()
            ->pending()
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        if ($events->isEmpty()) {
            return $stats;
        }

        if ($dryRun) {
            $stats['processed'] = $events->count();
            $stats['skipped'] = $events->count();

            return $stats;
        }

        $campaign = NotificationCampaign::create([
            'channel' => 'push',
            'name' => 'Subscriber points · '.now()->toDateString(),
            'heading' => 'Subscriber reward',
            'body' => 'Deposit push and OneSignal balance tag sync',
            'audience' => 'points_credit_events · notify_pending',
            'segment' => 'subscriber_points',
            'status' => 'queued',
            'payload' => ['programme' => 'subscriber_points', 'event_ids' => $events->pluck('id')->all()],
        ]);

        foreach ($events as $event) {
            $stats['processed']++;

            try {
                $this->dispatchEvent($event, $campaign);
                $stats['sent']++;
            } catch (Throwable $e) {
                $stats['failed']++;
                $event->update([
                    'attempts' => $event->attempts + 1,
                    'last_error' => $e->getMessage(),
                    'campaign_id' => $campaign->id,
                ]);
            }
        }

        $campaign->update([
            'status' => $stats['failed'] === 0 ? 'sent' : ($stats['sent'] === 0 ? 'failed' : 'sent'),
            'sent_at' => now(),
            'recipients' => $stats['sent'],
            'error_message' => $stats['failed'] > 0
                ? $stats['failed'].' event(s) failed — see points_credit_events.last_error'
                : null,
        ]);

        return $stats;
    }

    public function dispatchEvent(PointsCreditEvent $event, ?NotificationCampaign $campaign = null): void
    {
        if (config('push.driver') !== 'fcm' && ! $this->oneSignal->isConfigured()) {
            throw new RuntimeException('OneSignal credentials are missing.');
        }

        $user = $event->appUser();
        if (! $user) {
            throw new RuntimeException('No app_users row for user_id '.$event->user_id);
        }

        DB::transaction(function () use ($event, $user, $campaign) {
            /** @var PointsCreditEvent $locked */
            $locked = PointsCreditEvent::query()->whereKey($event->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->notify_pending) {
                return;
            }

            $balance = $locked->balance_after;
            if ($balance === null) {
                $current = (int) ($user->tags['points'] ?? 0);
                $balance = $current + (int) $locked->points_added;
            }

            $this->syncBalance($user, $locked, (int) $balance);
            $notificationId = null;
            $pushError = null;
            try {
                $notificationId = $this->sendDepositPush($user, $locked, $campaign);
            } catch (RuntimeException $exception) {
                if (config('push.driver') !== 'fcm') {
                    throw $exception;
                }
                $pushError = $exception->getMessage();
            }

            $locked->update([
                'notify_pending' => false,
                'balance_after' => $balance,
                'balance_synced_at' => now(),
                'push_sent_at' => $notificationId ? now() : null,
                'processed_at' => now(),
                'attempts' => $locked->attempts + 1,
                'last_error' => $notificationId ? null : ($pushError ?? 'No FCM device or OneSignal id for push.'),
                'onesignal_notification_id' => $notificationId,
                'campaign_id' => $campaign?->id,
            ]);
        });
    }

    protected function syncBalance(AppUser $user, PointsCreditEvent $event, int $balance): void
    {
        $tags = is_array($user->tags) ? $user->tags : [];
        $tags['points'] = (string) $balance;
        $tags['last_subscriber_reward'] = (string) $event->points_added;
        $user->tags = $tags;
        $user->save();

        if (config('push.driver') === 'fcm') {
            return;
        }

        $payload = [
            'points' => (string) $balance,
            'last_subscriber_reward' => (string) $event->points_added,
        ];

        $alias = filled($user->user_id)
            ? ['external_id', (string) $user->user_id]
            : ['onesignal_id', (string) $user->onesignal_id];

        if ($alias[1] === '') {
            throw new RuntimeException('User '.$user->id.' has no external_id or onesignal_id for tag sync.');
        }

        $this->oneSignal->updateUserTags($alias[0], $alias[1], $payload);
    }

    protected function sendDepositPush(AppUser $user, PointsCreditEvent $event, ?NotificationCampaign $campaign = null): ?string
    {
        $points = (int) $event->points_added;
        $heading = str_replace('{points}', (string) $points, (string) config('subscriber_points.push.heading'));
        $body = str_replace('{points}', (string) $points, (string) config('subscriber_points.push.body'));
        $url = config('subscriber_points.push.url') ?: null;
        $launchUrl = is_string($url) && $url !== '' ? $url : null;

        if (config('push.driver') === 'fcm' && $campaign) {
            $devices = PushDevice::query()->active()->where('app_user_id', $user->id)->get();
            if ($devices->isNotEmpty()) {
                return app(FcmCampaignSender::class)->sendToDevices($campaign, $devices, $heading, $body, $launchUrl);
            }
        }

        $onesignalIds = filled($user->onesignal_id) ? [(string) $user->onesignal_id] : [];
        $externalIds = $onesignalIds === [] && filled($user->user_id) ? [(string) $user->user_id] : [];

        if ($onesignalIds === [] && $externalIds === []) {
            throw new RuntimeException('User '.$user->user_id.' has no OneSignal id or external id for push.');
        }

        $payload = $this->oneSignal->buildAudiencePush(
            heading: $heading,
            content: $body,
            segments: [],
            onesignalIds: $onesignalIds,
            url: is_string($url) && $url !== '' ? $url : null,
            dataFeedAliases: ['rewards'],
            externalIds: $externalIds,
        );

        $response = $this->oneSignal->createNotification($payload);

        return isset($response['id']) ? (string) $response['id'] : null;
    }

    /**
     * @return Collection<int, PointsCreditEvent>
     */
    public function pending(int $limit = 50): Collection
    {
        return PointsCreditEvent::query()->pending()->latest()->limit($limit)->get();
    }
}
