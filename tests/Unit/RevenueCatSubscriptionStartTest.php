<?php

namespace Tests\Unit;

use App\Services\RevenueCatService;
use Tests\TestCase;

class RevenueCatSubscriptionStartTest extends TestCase
{
    public function test_latest_subscription_start_picks_the_most_recent_active_period(): void
    {
        $service = app(RevenueCatService::class);

        $start = $service->latestSubscriptionStartFromCustomer([
            'subscriptions' => [
                'items' => [
                    [
                        'status' => 'expired',
                        'starts_at' => '2024-01-01T00:00:00Z',
                    ],
                    [
                        'status' => 'active',
                        'starts_at' => '2026-04-20T00:00:00Z',
                    ],
                    [
                        'status' => 'active',
                        'starts_at' => '2025-11-01T00:00:00Z',
                    ],
                ],
            ],
        ]);

        $this->assertSame('2026-04-20T00:00:00Z', $start);
    }

    public function test_earliest_production_subscription_start_picks_the_oldest_period(): void
    {
        $service = app(RevenueCatService::class);

        $start = $service->earliestProductionSubscriptionStartFromCustomer([
            'subscriptions' => [
                'items' => [
                    [
                        'status' => 'active',
                        'environment' => 'production',
                        'starts_at' => '2025-11-01T00:00:00Z',
                    ],
                    [
                        'status' => 'expired',
                        'environment' => 'production',
                        'starts_at' => '2024-03-15T00:00:00Z',
                    ],
                ],
            ],
        ]);

        $this->assertSame('2024-03-15T00:00:00Z', $start);
        $this->assertSame(19, $service->subscriptionMonthsFromStartRaw($start, now()->parse('2025-10-15')));
    }
}
