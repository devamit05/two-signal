<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\CreditTransaction;
use App\Support\LiquidPreview;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CreditTransactionSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_noon_sync_records_the_month_balance_change(): void
    {
        config([
            'onesignal.bricksearch.api_base' => 'https://api.bricksearch.test',
            'onesignal.bricksearch.api_key' => 'test-key',
            'onesignal.data_feeds' => [],
        ]);

        AppUser::query()->create([
            'name' => 'Alex',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'tags' => [
                'firebase_uid' => 'fb_alex',
                'subscription_status' => 'active',
                'period_type' => 'monthly',
                'original_purchase_date' => '2026-09-22',
            ],
        ]);

        Http::fake([
            'https://api.bricksearch.test/stud-points/*' => Http::sequence()
                ->push(['points' => 1200, 'userid' => 'fb_alex'])
                ->push(['points' => 1150, 'userid' => 'fb_alex']),
        ]);

        Carbon::setTestNow('2026-10-22 12:00:00');

        $this->artisan('credits:sync-transactions')->assertSuccessful();

        $opening = CreditTransaction::query()->first();
        $this->assertSame(0, $opening->points_delta);
        $this->assertSame(1200, $opening->balance);
        $this->assertSame('2026-10', $opening->statement_month);

        Carbon::setTestNow('2026-10-23 12:00:00');
        $this->artisan('credits:sync-transactions')->assertSuccessful();
        $this->assertSame(1, CreditTransaction::query()->count());

        Carbon::setTestNow('2026-11-22 12:00:00');
        $this->artisan('credits:sync-transactions')->assertSuccessful();

        $change = CreditTransaction::query()->whereDate('occurred_on', '2026-11-22')->first();
        $this->assertSame(-50, $change->points_delta);
        $this->assertSame(1150, $change->balance);
        $this->assertSame(2, CreditTransaction::query()->count());

        Carbon::setTestNow();
    }

    public function test_statement_context_lists_the_months_credit_changes(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Alex',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => [
                'firebase_uid' => 'fb_alex',
                'subscription_status' => 'active',
                'period_type' => 'monthly',
                'original_purchase_date' => '2026-10-01',
            ],
        ]);

        CreditTransaction::query()->create([
            'firebase_uid' => 'fb_alex',
            'statement_month' => '2026-10',
            'occurred_on' => '2026-10-22',
            'points_delta' => 0,
            'balance' => 1200,
            'description' => 'Opening balance',
        ]);
        CreditTransaction::query()->create([
            'firebase_uid' => 'fb_alex',
            'statement_month' => '2026-10',
            'occurred_on' => '2026-10-23',
            'points_delta' => -50,
            'balance' => 1150,
            'description' => 'Credits used',
        ]);

        Carbon::setTestNow('2026-10-28 12:00:00');
        $html = LiquidPreview::contextForUser($user)['context']['credit_activity'];
        Carbon::setTestNow();

        $this->assertStringContainsString('Credits used', $html);
        $this->assertStringContainsString('-50', $html);
        $this->assertStringNotContainsString('Opening balance', $html);
    }
}
