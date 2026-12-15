<?php

namespace App\Support;

class OneSignalPlanLimits
{
    /**
     * @return array{
     *     plan: string,
     *     plan_label: string,
     *     api_limits: list<array{key: string, label: string, allowed: int, unit: string, notes: string}>,
     *     message_volume: array{multiplier: int, window: string, subscribed: int, allowed: int, notes: string}
     * }
     */
    public static function summary(int $messageablePlayers = 0): array
    {
        $plan = strtolower((string) config('onesignal.plan', 'paid'));
        if (! in_array($plan, ['free', 'paid'], true)) {
            $plan = 'paid';
        }

        $apiLimits = [];
        foreach ((array) config('onesignal.rate_limits', []) as $key => $row) {
            $allowed = (int) ($row[$plan] ?? $row['paid'] ?? 0);
            $apiLimits[] = [
                'key' => (string) $key,
                'label' => (string) ($row['label'] ?? $key),
                'allowed' => $allowed,
                'unit' => (string) ($row['unit'] ?? 'requests/sec/app'),
                'notes' => (string) ($row['notes'] ?? ''),
            ];
        }

        $subscribed = max(0, $messageablePlayers);

        return [
            'plan' => $plan,
            'plan_label' => $plan === 'free' ? 'Free' : 'Paid',
            'api_limits' => $apiLimits,
            'message_volume' => [
                'multiplier' => 10,
                'window' => '15 minutes',
                'subscribed' => $subscribed,
                'allowed' => $subscribed * 10,
                'notes' => 'Rolling window. Exceeding this can temporarily disable the app. API 429s never disable the app.',
            ],
        ];
    }
}
