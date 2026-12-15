<?php

namespace App\Jobs;

use App\Exceptions\FcmRequestException;
use App\Models\NotificationCampaign;
use App\Models\PushDelivery;
use App\Models\PushDevice;
use App\Services\Fcm\FcmClient;
use App\Support\MessagePersonalizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendFcmChunk implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [5, 15, 30];

    /**
     * @param  list<int>  $deviceIds
     */
    public function __construct(
        public int $campaignId,
        public array $deviceIds,
        public string $title,
        public string $body,
        public ?string $url = null,
        public ?string $imageUrl = null,
        public bool $personalized = false,
    ) {}

    public function handle(FcmClient $client): void
    {
        $devices = PushDevice::query()
            ->with('appUser')
            ->whereIn('id', $this->deviceIds)
            ->get();

        foreach ($devices as $device) {
            if ($device->disabled_at !== null) {
                continue;
            }

            $this->sendOne($client, $device);
        }

        $this->markCampaignSent();
    }

    public function failed(?Throwable $exception): void
    {
        NotificationCampaign::query()->whereKey($this->campaignId)->update([
            'status' => 'failed',
            'error_message' => $exception?->getMessage(),
        ]);
    }

    private function sendOne(FcmClient $client, PushDevice $device): void
    {
        $delivery = $this->claim($device);
        if ($delivery === null) {
            return;
        }

        $rendered = $this->rendered($device);
        $data = ['delivery_id' => (string) $delivery->id];
        if (is_string($rendered['url']) && $rendered['url'] !== '') {
            $data['url'] = $rendered['url'];
        }

        try {
            $messageId = $client->send(
                (string) $device->token,
                $rendered['title'],
                $rendered['body'],
                $data,
                $this->imageUrl,
                (string) $this->campaignId,
            );
        } catch (FcmRequestException $exception) {
            if ($exception->retryable) {
                throw $exception;
            }

            if ($exception->invalidToken) {
                $device->forceFill([
                    'disabled_at' => now(),
                    'disabled_reason' => strtolower((string) $exception->errorCode),
                ])->save();
            }

            $delivery->forceFill([
                'status' => $exception->invalidToken ? 'invalid_token' : 'failed',
                'error_code' => $exception->errorCode,
                'sent_at' => now(),
            ])->save();

            return;
        }

        $delivery->forceFill([
            'status' => 'accepted',
            'fcm_message_id' => $messageId,
            'error_code' => null,
            'sent_at' => now(),
        ])->save();
    }

    private function claim(PushDevice $device): ?PushDelivery
    {
        return DB::transaction(function () use ($device) {
            $existing = PushDelivery::query()
                ->where('notification_campaign_id', $this->campaignId)
                ->where('push_device_id', $device->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status !== 'queued') {
                return null;
            }

            if ($existing) {
                return $existing;
            }

            return PushDelivery::query()->create([
                'notification_campaign_id' => $this->campaignId,
                'push_device_id' => $device->id,
                'status' => 'queued',
            ]);
        });
    }

    /**
     * @return array{title: string, body: string, url: ?string}
     */
    private function rendered(PushDevice $device): array
    {
        if (! $this->personalized || $device->appUser === null) {
            return [
                'title' => $this->title,
                'body' => $this->body,
                'url' => $this->url,
            ];
        }

        $rendered = MessagePersonalizer::renderForUser($device->appUser, [
            'heading' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ]);

        return [
            'title' => (string) ($rendered['heading'] ?? $this->title),
            'body' => (string) ($rendered['body'] ?? $this->body),
            'url' => isset($rendered['url']) ? (string) $rendered['url'] : $this->url,
        ];
    }

    private function markCampaignSent(): void
    {
        $accepted = PushDelivery::query()
            ->where('notification_campaign_id', $this->campaignId)
            ->where('status', 'accepted')
            ->count();

        NotificationCampaign::query()->whereKey($this->campaignId)->update([
            'status' => 'sent',
            'sent_at' => now(),
            'recipients' => $accepted,
        ]);
    }
}
