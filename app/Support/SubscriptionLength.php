<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class SubscriptionLength
{
    /**
     * Paid months and the current streak, derived only from subscription periods.
     * Gaps with no period are excluded. Refunded periods are excluded. Trials add
     * zero months but still connect a streak when the next paid period follows them.
     *
     * @param  list<array<string, mixed>>  $periods
     * @return array{
     *     total_paid_months: int,
     *     consecutive_months: int,
     *     original_start_at: ?CarbonInterface,
     *     current_streak_started_at: ?CarbonInterface,
     *     next_subscription_month: ?int
     * }
     */
    public static function fromPeriods(array $periods, int $streakGapDays = 3): array
    {
        $normalized = [];
        foreach ($periods as $period) {
            if (! empty($period['refunded_at'])) {
                continue;
            }

            $start = self::carbon($period['starts_at'] ?? null);
            if ($start === null) {
                continue;
            }

            $type = strtolower((string) ($period['period_type'] ?? 'normal'));
            $paid = $type === 'trial' ? 0 : max(0, (int) ($period['paid_months'] ?? 0));

            $normalized[] = [
                'start' => $start,
                'end' => self::carbon($period['ends_at'] ?? null) ?? $start->copy(),
                'paid' => $paid,
            ];
        }

        usort($normalized, fn (array $left, array $right) => $left['start']->getTimestamp() <=> $right['start']->getTimestamp());

        $total = 0;
        $original = null;
        foreach ($normalized as $period) {
            if ($period['paid'] <= 0) {
                continue;
            }
            $total += $period['paid'];
            if ($original === null || $period['start']->lt($original)) {
                $original = $period['start'];
            }
        }

        $streaks = [];
        $current = [];
        $previousEnd = null;
        foreach ($normalized as $period) {
            if ($current !== [] && $previousEnd !== null && $period['start']->gt($previousEnd->copy()->addDays($streakGapDays))) {
                $streaks[] = $current;
                $current = [];
                $previousEnd = null;
            }

            $current[] = $period;
            if ($previousEnd === null || $period['end']->gt($previousEnd)) {
                $previousEnd = $period['end'];
            }
        }
        if ($current !== []) {
            $streaks[] = $current;
        }

        $last = $streaks === [] ? [] : $streaks[array_key_last($streaks)];
        $consecutive = 0;
        $streakStart = null;
        foreach ($last as $period) {
            $consecutive += $period['paid'];
            if ($period['paid'] > 0 && ($streakStart === null || $period['start']->lt($streakStart))) {
                $streakStart = $period['start'];
            }
        }

        return [
            'total_paid_months' => $total,
            'consecutive_months' => $consecutive,
            'original_start_at' => $original,
            'current_streak_started_at' => $streakStart,
            'next_subscription_month' => $consecutive > 0 ? $consecutive + 1 : null,
        ];
    }

    private static function carbon(mixed $value): ?CarbonInterface
    {
        if ($value instanceof CarbonInterface) {
            return Carbon::instance($value);
        }
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value);
    }
}
