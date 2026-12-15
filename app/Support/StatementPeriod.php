<?php

namespace App\Support;

use Carbon\CarbonInterface;

class StatementPeriod
{
    public const FIRST_PERIOD_DAYS = 27;

    public const RECURRING_START_OFFSET_DAYS = 30;

    public const RECURRING_AFTER_PLAN_DAYS = 40;

    /**
     * @return array{from: CarbonInterface, to: CarbonInterface, from_label: string, to_label: string, range_label: string}|null
     */
    public static function forPlan(
        ?CarbonInterface $planStartedAt,
        ?CarbonInterface $lastStatementSentAt = null,
        ?CarbonInterface $asOf = null,
    ): ?array {
        if ($planStartedAt === null) {
            return null;
        }

        $timezone = config('app.timezone');
        $asOf = ($asOf ?? now())->copy()->timezone($timezone)->startOfDay();
        $planStart = $planStartedAt->copy()->timezone($timezone)->startOfDay();
        $daysSinceStart = $planStart->diffInDays($asOf);

        $useRecurring = $lastStatementSentAt !== null
            && $daysSinceStart > self::RECURRING_AFTER_PLAN_DAYS;

        if ($useRecurring) {
            $from = $lastStatementSentAt->copy()->timezone($timezone)->startOfDay()->addDays(self::RECURRING_START_OFFSET_DAYS);
            $to = $asOf;
        } else {
            $from = $planStart;
            $to = $planStart->copy()->addDays(self::FIRST_PERIOD_DAYS - 1);
        }

        if ($to->lessThan($from)) {
            $to = $from->copy();
        }

        return self::labels($from, $to);
    }

    /**
     * @return array{from: CarbonInterface, to: CarbonInterface, from_label: string, to_label: string, range_label: string}
     */
    private static function labels(CarbonInterface $from, CarbonInterface $to): array
    {
        $fromLabel = $from->format('j M Y');
        $toLabel = $to->format('j M Y');

        return [
            'from' => $from,
            'to' => $to,
            'from_label' => $fromLabel,
            'to_label' => $toLabel,
            'range_label' => $fromLabel.' – '.$toLabel,
        ];
    }
}
