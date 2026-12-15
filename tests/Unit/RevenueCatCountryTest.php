<?php

namespace Tests\Unit;

use App\Services\RevenueCatService;
use App\Support\SubscriptionPlan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RevenueCatCountryTest extends TestCase
{
    public function test_country_prefers_customer_last_seen_country(): void
    {
        $service = app(RevenueCatService::class);

        $this->assertSame('US', $service->countryFromCustomer([
            'last_seen_country' => 'us',
            'attributes' => ['items' => [
                ['name' => '$ipCountry', 'value' => 'GB'],
            ]],
        ]));
    }

    public function test_country_falls_back_to_ip_country_attribute(): void
    {
        $service = app(RevenueCatService::class);

        $this->assertSame('DE', $service->countryFromCustomer([
            'attributes' => ['items' => [
                ['name' => '$ipCountry', 'value' => 'de'],
            ]],
        ]));
        $this->assertNull($service->countryFromCustomer(['attributes' => ['items' => []]]));
    }

    public function test_import_identity_stores_currency_from_revenuecat_country(): void
    {
        config([
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
        ]);

        Http::fake([
            'api.revenuecat.com/*' => Http::response([
                'id' => 'rc-us',
                'last_seen_country' => 'US',
                'attributes' => ['items' => []],
                'subscriptions' => ['items' => [
                    [
                        'product_id' => 'bricksearch_premium_monthly',
                        'status' => 'active',
                        'store' => 'play_store',
                    ],
                ]],
            ]),
            '*' => Http::response(['data' => []], 404),
        ]);

        $resolved = app(RevenueCatService::class)->resolveImportIdentity(
            'os-1',
            'firebase-us',
            []
        );

        $this->assertSame('US', $resolved['country']);
        $this->assertSame('USD', $resolved['currency']);
        $this->assertSame('bricksearch_premium_monthly', $resolved['product_id']);
        $this->assertSame('rc-us', $resolved['revenuecat_id']);
    }

    public function test_email_lookup_uses_the_matching_customer_subscription_start(): void
    {
        config([
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
            'app.timezone' => 'UTC',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/customers?') || str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '/customers')) {
                return Http::response([
                    'items' => [
                        ['id' => 'anon-empty'],
                        ['id' => 'anon-other'],
                        ['id' => 'andrew'],
                    ],
                ]);
            }
            if (str_contains($url, '/andrew/subscriptions')) {
                return Http::response([
                    'items' => [[
                        'status' => 'active',
                        'gives_access' => true,
                        'product_id' => 'prod01a1a73819',
                        'starts_at' => 1730889167450,
                        'current_period_ends_at' => 1793351955489,
                        'store' => 'play_store',
                    ]],
                ]);
            }
            if (str_contains($url, '/customers/andrew')) {
                return Http::response([
                    'id' => 'andrew',
                    'attributes' => ['items' => [
                        ['name' => '$email', 'value' => 'andrewtuft9@gmail.com'],
                        ['name' => '$displayName', 'value' => 'Andrew Tuft'],
                    ]],
                ]);
            }
            if (str_contains($url, '/subscriptions')) {
                return Http::response(['items' => []]);
            }

            return Http::response([
                'id' => 'anon-empty',
                'attributes' => ['items' => []],
            ]);
        });

        $service = app(RevenueCatService::class);
        $customer = $service->customerByEmail('andrewtuft9@gmail.com');
        $plan = SubscriptionPlan::fromTags($service->planTagsFromCustomer($customer), true);

        $this->assertSame('andrew', $customer['id'] ?? null);
        $this->assertSame('6 Nov 2024', $plan->startedLabel());
    }

    public function test_email_lookup_prefers_the_production_subscription_over_sandbox(): void
    {
        config([
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
            'app.timezone' => 'UTC',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/customers?') || str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '/customers')) {
                return Http::response([
                    'items' => [
                        ['id' => 'sandbox-ios'],
                        ['id' => 'play-annual'],
                    ],
                ]);
            }
            if (str_contains($url, '/sandbox-ios/subscriptions')) {
                return Http::response([
                    'items' => [
                        [
                            'status' => 'expired',
                            'environment' => 'sandbox',
                            'gives_access' => false,
                            'product_id' => 'prod-sandbox',
                            'starts_at' => 1710000000000,
                            'store' => 'app_store',
                        ],
                        [
                            'status' => 'active',
                            'environment' => 'sandbox',
                            'gives_access' => true,
                            'auto_renewal_status' => 'will_not_renew',
                            'product_id' => 'prod-sandbox',
                            'starts_at' => 1792054007000,
                            'current_period_ends_at' => 1793119836000,
                            'store' => 'app_store',
                        ],
                    ],
                ]);
            }
            if (str_contains($url, '/play-annual/subscriptions')) {
                return Http::response([
                    'items' => [[
                        'status' => 'active',
                        'environment' => 'production',
                        'gives_access' => true,
                        'auto_renewal_status' => 'will_renew',
                        'product_id' => 'prod01a1a73819',
                        'starts_at' => 1730889167450,
                        'current_period_ends_at' => 1793351955489,
                        'store' => 'play_store',
                    ]],
                ]);
            }
            if (str_contains($url, '/customers/')) {
                $id = str_contains($url, 'play-annual') ? 'play-annual' : 'sandbox-ios';

                return Http::response([
                    'id' => $id,
                    'attributes' => ['items' => [
                        ['name' => '$email', 'value' => 'andrewtuft9@gmail.com'],
                        ['name' => '$displayName', 'value' => 'Andrew Tuft'],
                    ]],
                ]);
            }

            return Http::response(['message' => 'not found'], 404);
        });

        $service = app(RevenueCatService::class);
        $customer = $service->customerByEmail('andrewtuft9@gmail.com');
        $plan = SubscriptionPlan::fromTags($service->planTagsFromCustomer($customer), true);

        $this->assertSame('play-annual', $customer['id'] ?? null);
        $this->assertSame('6 Nov 2024', $plan->startedLabel());
        $this->assertSame('30 Oct 2026', $plan->expiresLabel());
        $this->assertSame('android', $plan->platform);
        $this->assertSame([], $plan->autoRenewManageLinks());
    }
}
