<?php

namespace Tests\Unit;

use App\Support\LiquidPreview;
use App\Support\StatementPeriod;
use App\Models\AppUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatementPeriodFromPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_statement_period_anchors_to_revenuecat_start_not_first_seen(): void
    {
        config(['app.timezone' => 'Europe/London']);

        $user = AppUser::query()->create([
            'name' => 'Sam',
            'user_id' => 'firebase-sam',
            'first_seen' => now()->parse('2020-01-01'),
            'tags' => [
                'subscription_status' => 'active',
                'starts_at' => '2026-04-20',
            ],
        ]);

        $context = LiquidPreview::contextForUser($user)['context'];

        $this->assertSame('20 Apr 2026', $context['user']['first_seen']);
        $this->assertSame('20 Apr 2026 – 16 May 2026', $context['statement_period']);

        $period = StatementPeriod::forPlan(
            \Carbon\Carbon::parse('2026-04-20'),
            null,
            now()->parse('2026-05-16'),
        );
        $this->assertSame($context['statement_period'], $period['range_label']);
    }
}
