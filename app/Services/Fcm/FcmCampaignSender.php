<?php

namespace App\Services\Fcm;

use App\Jobs\SendFcmChunk;
use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\PushDelivery;
use App\Models\PushDevice;
use App\Services\OneSignalService;
use App\Support\DynamicValueCatalog;
use App\Support\MessagePersonalizer;
use App\Support\SegmentCatalog;
use Illuminate\Support\Collection;
use RuntimeException;

class FcmCampaignSender
{
    /**
     * @param  array<string, mixed>  $audience
     * @param  array{heading: string, body: string, url: ?string, image_url: ?string}  $content
     * @return array{fcm_devices: int, onesignal: int}
     */
    public function send(NotificationCampaign $campaign, array $audience, array $content, ?string $sendAfter = null): array
    {
        if (! empty($audience['is_onesignal_segments'])) {
            throw new RuntimeException('OneSignal segments cannot be sent through FCM. Use Twosignal filters.');
        }

        if (filled($content['template_id'] ?? null)) {
            throw new RuntimeException('OneSignal templates are not used for FCM. Put the copy in the heading and body.');
        }

        [$devices, $onesignalIds, $externalIds] = $this->split($audience);
        $personalized = MessagePersonalizer::containsLiquid($content['heading'], $content['body'], (string) ($content['url'] ?? ''))
            || MessagePersonalizer::needsLocalPersonalization($content['heading'], $content['body'], (string) ($content['url'] ?? ''));

        $title = $personalized ? $content['heading'] : DynamicValueCatalog::expandAliases($content['heading']);
        $body = $personalized ? $content['body'] : DynamicValueCatalog::expandAliases($content['body']);
        $url = $content['url'] ?? null;
        if (! $personalized && is_string($url) && $url !== '') {
            $url = DynamicValueCatalog::expandAliases($url);
        }

        $deviceIds = $devices->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (array_chunk($deviceIds, 500) as $chunk) {
            $job = new SendFcmChunk(
                $campaign->id,
                $chunk,
                $title,
                $body,
                is_string($url) && $url !== '' ? $url : null,
                $content['image_url'] ?? null,
                $personalized,
            );

            if ($sendAfter) {
                dispatch($job)->delay($sendAfter);
            } else {
                dispatch($job);
            }
        }

        $onesignalSent = $this->sendOneSignalFallback(
            $onesignalIds,
            $externalIds,
            $content['heading'],
            $content['body'],
            $content['url'] ?? null,
            $content['image_url'] ?? null,
            $sendAfter,
        );

        if ($deviceIds === [] && $onesignalSent === 0) {
            throw new RuntimeException('No FCM devices or OneSignal recipients for this audience.');
        }

        if ($sendAfter) {
            $campaign->update([
                'status' => 'scheduled',
                'scheduled_at' => $sendAfter,
            ]);
        } elseif ($deviceIds === []) {
            $campaign->update([
                'status' => 'sent',
                'sent_at' => now(),
                'recipients' => $onesignalSent,
            ]);
        }

        return [
            'fcm_devices' => count($deviceIds),
            'onesignal' => $onesignalSent,
        ];
    }

    /**
     * @param  Collection<int, PushDevice>  $devices
     */
    public function sendToDevices(NotificationCampaign $campaign, Collection $devices, string $title, string $body, ?string $url): ?string
    {
        $ids = $devices->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            dispatch(new SendFcmChunk($campaign->id, $chunk, $title, $body, $url, null, false));
        }

        if ($ids === []) {
            return null;
        }

        $id = PushDelivery::query()
            ->where('notification_campaign_id', $campaign->id)
            ->where('status', 'accepted')
            ->value('fcm_message_id');

        return is_string($id) && $id !== '' ? $id : 'fcm';
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return array{0: Collection<int, PushDevice>, 1: list<string>, 2: list<string>}
     */
    private function split(array $audience): array
    {
        $userIds = array_values(array_filter(array_map('intval', (array) ($audience['app_user_ids'] ?? []))));
        if ($userIds !== []) {
            return $this->splitUserIds($userIds, (array) ($audience['onesignal_ids'] ?? []), (array) ($audience['external_ids'] ?? []));
        }

        $devices = PushDevice::query()
            ->active()
            ->whereIn('app_user_id', SegmentCatalog::queryIntersection(
                (array) ($audience['segment_keys'] ?? []),
                (array) ($audience['tag_filters'] ?? []),
                false,
            )->select('app_users.id'))
            ->get();

        $covered = $devices->pluck('app_user_id')->map(fn ($id) => (int) $id)->all();
        $fallback = SegmentCatalog::queryIntersection(
            (array) ($audience['segment_keys'] ?? []),
            (array) ($audience['tag_filters'] ?? []),
        )->when($covered !== [], fn ($query) => $query->whereNotIn('id', $covered))
            ->pluck('onesignal_id')
            ->filter(fn ($id) => filled($id))
            ->unique()
            ->values()
            ->all();

        return [$devices, $fallback, []];
    }

    /**
     * @param  list<int>  $userIds
     * @param  list<string>  $onesignalIds
     * @param  list<string>  $externalIds
     * @return array{0: Collection<int, PushDevice>, 1: list<string>, 2: list<string>}
     */
    private function splitUserIds(array $userIds, array $onesignalIds, array $externalIds): array
    {
        $devices = PushDevice::query()->active()->whereIn('app_user_id', $userIds)->get();
        $covered = $devices->pluck('app_user_id')->map(fn ($id) => (int) $id)->all();
        $uncovered = array_values(array_diff($userIds, $covered));
        if ($uncovered === []) {
            return [$devices, [], []];
        }

        $fallback = AppUser::query()
            ->whereIn('id', $uncovered)
            ->whereNotNull('onesignal_id')
            ->where('onesignal_id', '!=', '')
            ->pluck('onesignal_id')
            ->filter(fn ($id) => filled($id))
            ->values()
            ->all();

        if ($fallback !== []) {
            return [$devices, $fallback, []];
        }

        return [$devices, [], array_values(array_filter($externalIds))];
    }

    /**
     * @param  list<string>  $onesignalIds
     * @param  list<string>  $externalIds
     */
    private function sendOneSignalFallback(
        array $onesignalIds,
        array $externalIds,
        string $heading,
        string $body,
        ?string $url,
        ?string $imageUrl,
        ?string $sendAfter,
    ): int {
        if ($onesignalIds === [] && $externalIds === []) {
            return 0;
        }

        $oneSignal = app(OneSignalService::class);
        if (! $oneSignal->isConfigured()) {
            return 0;
        }

        $expandedUrl = is_string($url) && $url !== '' ? DynamicValueCatalog::expandAliases($url) : null;
        $payload = $oneSignal->buildAudiencePush(
            heading: DynamicValueCatalog::expandAliases($heading),
            content: DynamicValueCatalog::expandAliases($body),
            segments: [],
            onesignalIds: $onesignalIds,
            url: $expandedUrl,
            sendAfter: $sendAfter,
            imageUrl: $imageUrl,
            externalIds: $onesignalIds === [] ? $externalIds : [],
        );
        $oneSignal->createNotification($payload);

        return $onesignalIds !== [] ? count($onesignalIds) : count($externalIds);
    }
}
