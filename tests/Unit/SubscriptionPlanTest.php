<?php

namespace Tests\Unit;

use App\Models\AppUser;
use App\Support\EmailHtml;
use App\Support\StatementHtml;
use App\Support\StatementProgress;
use App\Support\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_subscriber_gets_premium_monthly_and_50_credits(): void
    {
        $plan = SubscriptionPlan::fromTags([
            'plan' => 'premium',
            'subscription_status' => 'active',
            'period_type' => 'monthly',
            'original_purchase_date' => '2026-01-12',
            'expiration_date' => '2026-02-12',
            'will_renew' => 'true',
        ]);

        $this->assertTrue($plan->active);
        $this->assertSame('Plan: Premium, Monthly', $plan->headline());
        $this->assertSame('50 gifted per month', $plan->creditsLine());
        $this->assertSame('12 Jan 2026', $plan->startedLabel());
        $this->assertSame('12 Feb 2026', $plan->expiresLabel());
        $this->assertSame('On', $plan->autoRenewLabel());
    }

    public function test_annual_subscriber_still_gets_50_credits_per_month(): void
    {
        $plan = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'product_id' => 'bricksearch_premium_annual',
            'will_renew' => 'false',
        ]);

        $this->assertSame('Plan: Premium, Annual', $plan->headline());
        $this->assertSame('50 gifted per month', $plan->creditsLine());
        $this->assertSame('Off', $plan->autoRenewLabel());
    }

    public function test_auto_renew_off_adds_a_store_link_for_the_users_platform(): void
    {
        $ios = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'will_renew' => 'false',
            'platform' => 'ios',
        ]);
        $android = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'will_renew' => 'no',
            'product_id' => 'bricksearch_premium_monthly',
        ], false, 'android');

        $iosHtml = EmailHtml::fragment('Balance.', null, $ios, true, 100);
        $androidHtml = EmailHtml::fragment('Balance.', null, $android, true, 100);
        $onHtml = EmailHtml::fragment('Balance.', null, SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'will_renew' => 'true',
            'platform' => 'ios',
        ]), true, 100);

        $this->assertStringContainsString('Turn on auto-renew', $iosHtml);
        $this->assertStringContainsString('>Plan</div>', $iosHtml);
        $this->assertStringContainsString('Credits', $iosHtml);
        $this->assertStringContainsString('https://apps.apple.com/account/subscriptions', $iosHtml);
        $this->assertStringNotContainsString('play.google.com', $iosHtml);
        $this->assertStringNotContainsString('Auto-renewal:', $iosHtml);
        $this->assertStringContainsString('https://play.google.com/store/account/subscriptions?sku=bricksearch_premium_monthly&amp;package=com.bricksearch.bricksearch', $androidHtml);
        $this->assertStringNotContainsString('apps.apple.com', $androidHtml);
        $this->assertStringNotContainsString('Turn on auto-renew', $onHtml);
        $this->assertStringContainsString('Auto-renewal:', $onHtml);
        $this->assertStringContainsString('>ON<', $onHtml);
        $this->assertStringNotContainsString('50 gifted per month', $onHtml);
    }

    public function test_auto_renew_link_follows_the_subscription_store(): void
    {
        $ios = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'will_renew' => 'will_not_renew',
            'store' => 'app_store',
        ], false, 'android');
        $android = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'will_renew' => 'will_not_renew',
            'store' => 'play_store',
        ]);

        $this->assertSame('ios', $ios->platform);
        $this->assertSame('Off', $ios->autoRenewLabel());
        $this->assertSame('android', $android->platform);
        $this->assertSame(
            [['url' => SubscriptionPlan::AUTO_RENEW_IOS_URL, 'label' => 'Turn on auto-renew']],
            $ios->autoRenewManageLinks(),
        );
        $this->assertSame(
            [['url' => $android->androidAutoRenewUrl(), 'label' => 'Turn on auto-renew']],
            $android->autoRenewManageLinks(),
        );
    }

    public function test_promotional_access_uses_the_customers_app_store_device(): void
    {
        $plan = SubscriptionPlan::fromTags(app(\App\Services\RevenueCatService::class)->planTagsFromCustomer([
            'id' => 'tim',
            'subscriptions' => ['items' => [
                [
                    'status' => 'active',
                    'environment' => 'production',
                    'gives_access' => true,
                    'store' => 'promotional',
                    'auto_renewal_status' => 'will_not_renew',
                    'starts_at' => 1758067200000,
                    'product_id' => 'promo',
                ],
                [
                    'status' => 'expired',
                    'environment' => 'production',
                    'gives_access' => false,
                    'store' => 'app_store',
                    'starts_at' => 1700000000000,
                    'product_id' => 'ios-prod',
                ],
                [
                    'status' => 'active',
                    'environment' => 'sandbox',
                    'gives_access' => true,
                    'store' => 'play_store',
                    'starts_at' => 1790000000000,
                    'product_id' => 'sandbox-android',
                ],
            ]],
        ]));

        $this->assertSame('ios', $plan->platform);
        $this->assertSame('Off', $plan->autoRenewLabel());
        $this->assertSame(
            [['url' => SubscriptionPlan::AUTO_RENEW_IOS_URL, 'label' => 'Turn on auto-renew']],
            $plan->autoRenewManageLinks(),
        );
    }

    public function test_statement_preview_injects_the_plan_section(): void
    {
        $plan = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'period_type' => 'monthly',
            'will_renew' => 'yes',
        ], true);

        $html = EmailHtml::fragment(
            'Here is this month’s balance of {{ credits }}.',
            null,
            $plan,
            true,
            1280
        );

        $this->assertStringContainsString('Subscription:', $html);
        $this->assertStringContainsString('Monthly', $html);
        $this->assertStringContainsString('Start:', $html);
        $this->assertStringContainsString('Expiry / Renewal:', $html);
        $this->assertStringContainsString('Auto-renewal:', $html);
        $this->assertStringContainsString('>ON<', $html);
        $this->assertStringContainsString('User ID:', $html);
        $this->assertStringContainsString('Email:', $html);
        $this->assertStringNotContainsString('Plan: Premium, Monthly', $html);
        $this->assertStringNotContainsString('50 gifted per month', $html);
        $this->assertStringNotContainsString('You get 50 credits per month.', $html);
        $this->assertStringContainsString('1,280 credits', $html);
        $this->assertStringContainsString('You are 720 away from a £20 LEGO Gift Voucher, with gifted credits you will reach that in at least 15 months', $html);
        $this->assertStringContainsString('statement-layout', $html);
        $this->assertStringContainsString('width="42%"', $html);
        $this->assertStringContainsString('background:#289dcc', $html);
        $this->assertTrue(StatementHtml::isStatement('Your credits statement'));
        $this->assertTrue(StatementHtml::isStatement('Hi', '{{ plan_section }}'));
        $this->assertSame(
            '{{ first_name }}, your Brick Search credits statement is ready',
            StatementHtml::subject(null, 'Your credits statement')
        );
        $this->assertSame(
            '{{ first_name }}, your Brick Search credits statement is ready',
            StatementHtml::DEFAULT_SUBJECT
        );
    }

    public function test_statement_template_skips_the_auto_balance_card(): void
    {
        $plan = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'period_type' => 'monthly',
            'will_renew' => 'yes',
        ], true);

        $html = EmailHtml::fragment(
            '<table><tr><td>Credits balance</td><td>{{ credits }}</td></tr></table><p>{{ voucher_progress }}</p>',
            null,
            $plan,
            true,
            1280
        );

        $this->assertStringNotContainsString('>Balance</div>', $html);
        $this->assertStringContainsString('away from a', $html);
        $this->assertTrue(StatementHtml::templateIncludesBalance('<td>Credits balance</td>'));
    }

    public function test_preview_falls_back_to_a_demo_plan_when_the_user_is_not_a_subscriber(): void
    {
        $plan = SubscriptionPlan::forPreview(null);

        $this->assertTrue($plan->active);
        $this->assertSame('Plan: Premium, Monthly', $plan->headline());
        $this->assertSame('On', $plan->autoRenewLabel());
        $this->assertFalse(SubscriptionPlan::fromUser(null)->active);
    }

    public function test_subscription_start_prefers_latest_revenuecat_starts_at_tag(): void
    {
        $plan = SubscriptionPlan::fromTags([
            'subscription_status' => 'active',
            'starts_at' => '2026-04-20',
            'original_purchase_date' => '2024-03-15',
        ]);

        $this->assertSame('20 Apr 2026', $plan->startedLabel());
    }

    public function test_subscription_start_does_not_use_app_first_seen(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Tim',
            'user_id' => 'firebase-tim',
            'onesignal_id' => 'os-tim',
            'first_seen' => now()->parse('2024-03-15'),
            'tags' => ['bs_email' => 'tim@example.com'],
        ]);

        $plan = SubscriptionPlan::forStatementPreview($user);

        $this->assertSame('—', $plan->startedLabel());
    }

    public function test_voucher_progress_uses_the_next_gift_card_threshold(): void
    {
        $this->assertSame(
            'You are 720 away from a £20 LEGO Gift Voucher, with gifted credits you will reach that in at least 15 months',
            StatementProgress::message(1280)
        );
        $this->assertSame(
            'You are 2,500 away from a $50 gift voucher, with gifted credits you will reach that in at least 50 months',
            StatementProgress::message(2500, '$')
        );
        $this->assertSame(
            'You are 50 away from a £20 LEGO Gift Voucher, with gifted credits you will reach that in at least 1 month',
            StatementProgress::message(1950)
        );
        $this->assertSame(15, StatementProgress::monthsUntil(720));
        $this->assertSame(1, StatementProgress::monthsUntil(1));
        $this->assertSame(2, StatementProgress::monthsUntil(51));
        $this->assertSame(
            'You are 1900 Brick Credits away from qualifying for a £20 LEGO e-gift card.',
            StatementProgress::qualifyLine(100)
        );
        $bar = StatementProgress::bar(100);
        $this->assertStringContainsString('voucher-progress-bar', $bar);
        $this->assertStringContainsString('>100<', $bar);
        $this->assertStringContainsString('Earned', $bar);
        $this->assertStringContainsString('>1900<', $bar);
        $this->assertStringContainsString('to go', $bar);
        $this->assertSame(
            'You are now able to redeem LEGO Gift vouchers.',
            StatementProgress::message(5000)
        );
        $this->assertSame('£', StatementProgress::currencySymbol(['locale' => 'en_GB']));
        $this->assertSame('$', StatementProgress::currencySymbol(['currency' => 'USD']));
        $this->assertSame('$', StatementProgress::currencySymbol(['country' => 'US']));
        $this->assertSame('€', StatementProgress::currencySymbol(['country' => 'DE']));
        $this->assertSame('$', StatementProgress::fromContext(['credits' => 100, 'currency' => '$'])['currency']);
        $this->assertSame('€', StatementProgress::fromContext(['credits' => 100, 'country' => 'IE'])['currency']);
    }
}
