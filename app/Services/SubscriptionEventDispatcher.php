<?php

namespace App\Services;

use App\Models\SubscriptionOutboundEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscriptionEventDispatcher
{
    /**
     * @return array{delivered: int, failed: int, pending: int}
     */
    public function deliverDue(bool $retryFailed = false): array
    {
        if ($retryFailed) {
            SubscriptionOutboundEvent::query()
                ->where('status', 'failed')
                ->update([
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                ]);
        }

        $stats = ['delivered' => 0, 'failed' => 0, 'pending' => 0];

        $events = SubscriptionOutboundEvent::query()
            ->where('status', 'pending')
            ->where(function ($query) {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(100)
            ->get();

        $endpoint = trim((string) config('subscription_events.endpoint'));
        $secret = trim((string) config('subscription_events.secret'));
        $enabled = (bool) config('subscription_events.enabled') && $endpoint !== '' && $secret !== '';

        foreach ($events as $event) {
            if (! $enabled) {
                $stats['pending']++;
                Log::channel('subscription_events')->info('subscription event left pending; endpoint is not configured', [
                    'event_id' => $event->event_id,
                    'event_type' => $event->event_type,
                ]);

                continue;
            }

            if (! str_starts_with($endpoint, 'https://') && ! app()->environment('local', 'testing')) {
                $event->forceFill([
                    'status' => 'failed',
                    'last_error' => 'endpoint must be https',
                    'last_attempt_at' => now(),
                    'attempts' => (int) $event->attempts + 1,
                    'next_attempt_at' => null,
                ])->save();
                $stats['failed']++;
                Log::channel('subscription_events')->warning('subscription event rejected non-https endpoint', [
                    'event_id' => $event->event_id,
                    'event_type' => $event->event_type,
                ]);

                continue;
            }

            $this->attempt($event, $endpoint, $secret, $stats);
        }

        return $stats;
    }

    /**
     * @param  array{delivered: int, failed: int, pending: int}  $stats
     */
    private function attempt(SubscriptionOutboundEvent $event, string $endpoint, string $secret, array &$stats): void
    {
        $body = json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($body)) {
            $this->markFailed($event, 'payload could not be encoded', null, $stats, false);

            return;
        }

        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');
        $signature = 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        try {
            $response = Http::timeout((int) config('subscription_events.timeout', 10))
                ->withHeaders([
                    'X-TwoSignal-Event-Id' => $event->event_id,
                    'X-TwoSignal-Timestamp' => $timestamp,
                    'X-TwoSignal-Signature' => $signature,
                    'Accept' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint);
        } catch (\Throwable $exception) {
            $this->markFailed($event, $exception->getMessage(), null, $stats, false);

            return;
        }

        $event->attempts = (int) $event->attempts + 1;
        $event->last_attempt_at = now();
        $event->last_response_status = $response->status();

        if ($response->successful()) {
            $event->status = 'delivered';
            $event->delivered_at = now();
            $event->last_error = null;
            $event->save();
            $stats['delivered']++;
            Log::channel('subscription_events')->info('subscription event delivered', [
                'event_id' => $event->event_id,
                'event_type' => $event->event_type,
                'status' => $response->status(),
            ]);

            return;
        }

        $this->markFailed($event, 'HTTP '.$response->status(), $response->status(), $stats, true);
    }

    /**
     * @param  array{delivered: int, failed: int, pending: int}  $stats
     */
    private function markFailed(
        SubscriptionOutboundEvent $event,
        string $error,
        ?int $status,
        array &$stats,
        bool $attemptAlreadyCounted,
    ): void {
        if (! $attemptAlreadyCounted) {
            $event->attempts = (int) $event->attempts + 1;
            $event->last_attempt_at = now();
        }
        if ($status !== null) {
            $event->last_response_status = $status;
        }

        $event->last_error = mb_substr($error, 0, 2000);
        $max = max(1, (int) config('subscription_events.max_attempts', 30));

        if ((int) $event->attempts >= $max) {
            $event->status = 'failed';
            $event->next_attempt_at = null;
            $stats['failed']++;
            Log::channel('subscription_events')->error('subscription event delivery failed', [
                'event_id' => $event->event_id,
                'event_type' => $event->event_type,
                'attempts' => $event->attempts,
            ]);
        } else {
            $event->status = 'pending';
            $event->next_attempt_at = now()->addMinutes($this->backoffMinutes((int) $event->attempts));
            $stats['pending']++;
            Log::channel('subscription_events')->warning('subscription event delivery will retry', [
                'event_id' => $event->event_id,
                'event_type' => $event->event_type,
                'attempts' => $event->attempts,
                'next_attempt_at' => $event->next_attempt_at?->toIso8601String(),
            ]);
        }

        $event->save();
    }

    private function backoffMinutes(int $attempts): int
    {
        return match (true) {
            $attempts <= 1 => 1,
            $attempts === 2 => 5,
            $attempts === 3 => 15,
            $attempts === 4 => 60,
            $attempts === 5 => 360,
            default => 720,
        };
    }
}
