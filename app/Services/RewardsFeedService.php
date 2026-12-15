<?php

namespace App\Services;

use App\Models\AppUser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RewardsFeedService
{
    /**
     * Fetch rewards/points for a user directly from BrickSearch (not OneSignal).
     *
     * @return array{data: array<string, mixed>, status: string, source: string}
     */
    public function fetchForUser(?AppUser $user, ?string $overrideId = null): array
    {
        $userId = $overrideId
            ?: (string) ($user?->tags['firebase_uid'] ?? '')
            ?: (string) ($user?->revenuecat_id ?: '')
            ?: (string) ($user?->user_id ?: '');

        $demo = [
            'points' => 1280,
            'userid' => $userId !== '' ? $userId : 'demo-user',
            'max_redeemable' => 1000,
            'min_redeemable' => 100,
            'last_updated' => now()->toIso8601String(),
        ];

        if ($userId === '') {
            return [
                'data' => $demo,
                'status' => 'demo (no user id / firebase_uid)',
                'source' => 'demo',
            ];
        }

        $base = rtrim((string) config('onesignal.bricksearch.api_base', 'https://api.bricksearch.app'), '/');
        $apiKey = (string) config('onesignal.bricksearch.api_key', '');
        $feeds = config('onesignal.data_feeds', []);
        $customUrl = is_array($feeds[0] ?? null) ? ($feeds[0]['url'] ?? null) : null;

        // Prefer explicit feed URL template if set, else stud-points GET.
        if (filled($customUrl)) {
            return $this->fetchCustomUrl((string) $customUrl, $userId, $demo);
        }

        if ($apiKey === '') {
            return [
                'data' => $demo,
                'status' => 'demo (set BRICKSEARCH_API_KEY to fetch live points)',
                'source' => 'demo',
            ];
        }

        $url = $base.'/stud-points/'.rawurlencode($userId).'?apiKey='.urlencode($apiKey);

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => 'Twosignal/1.0',
                ])
                ->get($url);

            if ($response->successful() && is_array($response->json())) {
                /** @var array<string, mixed> $json */
                $json = $response->json();

                return [
                    'data' => [
                        'points' => $json['points'] ?? null,
                        'userid' => $json['userid'] ?? $userId,
                        'max_redeemable' => $json['max_redeemable'] ?? null,
                        'min_redeemable' => $json['min_redeemable'] ?? null,
                        'last_updated' => $json['last_updated'] ?? null,
                    ],
                    'status' => 'live (BrickSearch stud-points)',
                    'source' => 'bricksearch',
                ];
            }

            Log::warning('Rewards feed HTTP '.$response->status(), ['url' => $base.'/stud-points/…', 'body' => $response->body()]);

            return [
                'data' => $demo,
                'status' => 'demo (stud-points HTTP '.$response->status().')',
                'source' => 'demo',
            ];
        } catch (\Throwable $e) {
            Log::warning('Rewards feed error: '.$e->getMessage());

            return [
                'data' => $demo,
                'status' => 'demo (feed error: '.$e->getMessage().')',
                'source' => 'demo',
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $demo
     * @return array{data: array<string, mixed>, status: string, source: string}
     */
    protected function fetchCustomUrl(string $urlTemplate, string $userId, array $demo): array
    {
        $url = str_replace(
            ['{{ subscription.external_id }}', '{{external_id}}', '{external_id}', '{firebase_uid}'],
            [$userId, $userId, $userId, $userId],
            $urlTemplate
        );

        $method = strtoupper((string) env('ONESIGNAL_DATA_FEED_REWARDS_METHOD', 'GET'));

        try {
            $request = Http::timeout(8)->acceptJson()->asJson()
                ->withHeaders(['User-Agent' => 'Twosignal/1.0']);

            $response = $method === 'POST'
                ? $request->post($url, [
                    'external_id' => $userId,
                    'firebase_uid' => $userId,
                ])
                : $request->get($url);

            if ($response->successful() && is_array($response->json())) {
                return [
                    'data' => $response->json(),
                    'status' => 'live (custom feed URL)',
                    'source' => 'custom',
                ];
            }

            return [
                'data' => $demo,
                'status' => 'demo (custom feed HTTP '.$response->status().')',
                'source' => 'demo',
            ];
        } catch (\Throwable $e) {
            return [
                'data' => $demo,
                'status' => 'demo (custom feed error: '.$e->getMessage().')',
                'source' => 'demo',
            ];
        }
    }
}
