<?php

namespace Tests\Unit;

use App\Support\SubscriptionLength;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class SubscriptionLengthTest extends TestCase
{
    public function test_monthly_and_annual_periods_sum_paid_months(): void
    {
        $monthly = SubscriptionLength::fromPeriods([
            $this->period('2026-01-02', '2026-02-02', 1, 'monthly'),
            $this->period('2026-02-02', '2026-03-02', 1, 'monthly'),
        ]);
        $annual = SubscriptionLength::fromPeriods([
            $this->period('2026-01-02', '2027-01-02', 12, 'annual'),
        ]);

        $this->assertSame(2, $monthly['total_paid_months']);
        $this->assertSame(2, $monthly['consecutive_months']);
        $this->assertSame(3, $monthly['next_subscription_month']);
        $this->assertSame(12, $annual['total_paid_months']);
        $this->assertSame(12, $annual['consecutive_months']);
    }

    public function test_a_gap_resets_consecutive_months_without_reducing_the_total(): void
    {
        $length = SubscriptionLength::fromPeriods([
            $this->period('2026-01-01', '2026-02-01', 1),
            $this->period('2026-06-01', '2026-07-01', 1),
        ], 3);

        $this->assertSame(2, $length['total_paid_months']);
        $this->assertSame(1, $length['consecutive_months']);
        $this->assertSame('2026-01-01', $length['original_start_at']->toDateString());
        $this->assertSame('2026-06-01', $length['current_streak_started_at']->toDateString());
    }

    public function test_a_pause_keeps_the_streak_without_adding_months(): void
    {
        $length = SubscriptionLength::fromPeriods([
            $this->period('2026-01-01', '2026-02-01', 1),
            $this->period('2026-02-01', '2026-04-01', 0, 'monthly', 'paused'),
            $this->period('2026-04-01', '2026-05-01', 1),
        ], 3);

        $this->assertSame(2, $length['total_paid_months']);
        $this->assertSame(2, $length['consecutive_months']);
        $this->assertSame('2026-01-01', $length['current_streak_started_at']->toDateString());
    }

    public function test_trials_add_no_paid_months_and_original_start_is_the_first_paid_period(): void
    {
        $length = SubscriptionLength::fromPeriods([
            $this->period('2026-01-01', '2026-01-08', 1, 'monthly', 'trial'),
            $this->period('2026-01-08', '2026-02-08', 1),
        ]);

        $this->assertSame(1, $length['total_paid_months']);
        $this->assertSame(1, $length['consecutive_months']);
        $this->assertSame('2026-01-08', $length['original_start_at']->toDateString());
    }

    public function test_monthly_to_annual_counts_each_paid_period(): void
    {
        $length = SubscriptionLength::fromPeriods([
            $this->period('2026-01-02', '2026-02-02', 1, 'monthly'),
            $this->period('2026-02-02', '2026-03-02', 1, 'monthly'),
            $this->period('2026-03-02', '2027-03-02', 12, 'annual'),
        ]);

        $this->assertSame(14, $length['total_paid_months']);
        $this->assertSame(14, $length['consecutive_months']);
    }

    public function test_refunded_periods_are_excluded_from_the_length(): void
    {
        $length = SubscriptionLength::fromPeriods([
            $this->period('2026-01-02', '2026-02-02', 1),
            $this->period('2026-02-02', '2026-03-02', 1, 'monthly', 'normal', '2026-02-03'),
        ]);

        $this->assertSame(1, $length['total_paid_months']);
        $this->assertSame(1, $length['consecutive_months']);
    }

    /**
     * @return array<string, mixed>
     */
    private function period(
        string $start,
        string $end,
        int $paid,
        string $plan = 'monthly',
        string $type = 'normal',
        ?string $refunded = null,
    ): array {
        return [
            'starts_at' => Carbon::parse($start),
            'ends_at' => Carbon::parse($end),
            'paid_months' => $paid,
            'plan_type' => $plan,
            'period_type' => $type,
            'refunded_at' => $refunded !== null ? Carbon::parse($refunded) : null,
        ];
    }
}
