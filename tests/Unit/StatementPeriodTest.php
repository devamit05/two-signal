<?php

namespace Tests\Unit;

use App\Support\StatementPeriod;
use Carbon\Carbon;
use Tests\TestCase;

class StatementPeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-28 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_first_statement_covers_day_one_to_day_twenty_seven(): void
    {
        $period = StatementPeriod::forPlan(Carbon::parse('2026-10-01'));

        $this->assertSame('1 Oct 2026 – 27 Oct 2026', $period['range_label']);
    }

    public function test_recurring_period_starts_thirty_days_after_the_last_statement(): void
    {
        $period = StatementPeriod::forPlan(
            Carbon::parse('2026-08-01'),
            Carbon::parse('2026-09-15'),
            Carbon::parse('2026-10-28'),
        );

        $this->assertSame('15 Oct 2026 – 28 Oct 2026', $period['range_label']);
    }

    public function test_recurring_logic_waits_until_forty_days_after_plan_start(): void
    {
        $period = StatementPeriod::forPlan(
            Carbon::parse('2026-10-01'),
            Carbon::parse('2026-10-20'),
            Carbon::parse('2026-11-05'),
        );

        $this->assertSame('1 Oct 2026 – 27 Oct 2026', $period['range_label']);
    }
}
