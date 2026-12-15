<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RevenueCatWebhookEvent;
use App\Services\SubscriptionHistoryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RevenueCatWebhookController extends Controller
{
    public function store(Request $request, SubscriptionHistoryService $history): JsonResponse
    {
        $payload = $request->all();
        $event = is_array($payload['event'] ?? null) ? $payload['event'] : $payload;
        $id = trim((string) ($event['id'] ?? ''));

        if ($id === '') {
            return response()->json(['error' => 'Missing event id'], 422);
        }

        $record = RevenueCatWebhookEvent::query()->firstOrCreate(
            ['rc_event_id' => $id],
            [
                'type' => (string) ($event['type'] ?? 'unknown'),
                'app_user_id_raw' => isset($event['app_user_id']) ? (string) $event['app_user_id'] : null,
                'event_timestamp' => $this->timestamp($event['event_timestamp_ms'] ?? null),
                'payload' => $payload,
            ]
        );

        if ($record->processed_at === null) {
            try {
                $history->ingestWebhookEvent($record);
            } catch (\Throwable $exception) {
                $record->forceFill([
                    'attempts' => (int) $record->attempts + 1,
                    'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                ])->save();
            }
        }

        return response()->json(['ok' => true]);
    }

    private function timestamp(mixed $milliseconds): ?Carbon
    {
        if ($milliseconds === null || $milliseconds === '' || ! is_numeric($milliseconds)) {
            return null;
        }

        $number = (int) $milliseconds;
        $seconds = $number > 9999999999 ? (int) floor($number / 1000) : $number;

        return Carbon::createFromTimestampUTC($seconds);
    }
}
