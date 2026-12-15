<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\CreditTransaction;
use App\Support\SubscriptionPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

class CreditTransactionSync
{
    public function __construct(private RewardsFeedService $rewards) {}

    /**
     * @return array{checked: int, recorded: int, unchanged: int, skipped: int}
     */
    public function syncMonth(?CarbonInterface $asOf = null, ?string $onlyUserId = null): array
    {
        $asOf = ($asOf ?? now())->copy()->timezone($this->timezone());
        $month = $asOf->format('Y-m');
        $day = $asOf->toDateString();

        $stats = ['checked' => 0, 'recorded' => 0, 'unchanged' => 0, 'skipped' => 0];

        $query = AppUser::query()->orderBy('id');
        if ($onlyUserId !== null && $onlyUserId !== '') {
            $query->where('user_id', $onlyUserId);
        }

        $query->chunkById(200, function ($users) use ($asOf, $month, $day, &$stats) {
            foreach ($users as $user) {
                $outcome = $this->syncUser($user, $asOf, $month, $day);
                if ($outcome === 'not_due') {
                    continue;
                }
                $stats['checked']++;
                $stats[$outcome]++;
            }
        });

        return $stats;
    }

    /**
     * @return 'recorded'|'unchanged'|'skipped'|'not_due'
     */
    public function syncUser(AppUser $user, CarbonInterface $asOf, string $month, string $day): string
    {
        $firebaseUid = $this->firebaseUid($user);
        if ($firebaseUid === '') {
            return 'skipped';
        }

        if (! $this->renewsOn($user, $asOf)) {
            return 'not_due';
        }

        $result = $this->rewards->fetchForUser($user, $firebaseUid);
        if (($result['source'] ?? '') !== 'bricksearch' || ! is_numeric($result['data']['points'] ?? null)) {
            Log::info('Credit transaction sync skipped user', [
                'user_id' => $firebaseUid,
                'status' => $result['status'] ?? 'unknown',
            ]);

            return 'skipped';
        }

        $balance = (int) $result['data']['points'];
        $previous = CreditTransaction::query()
            ->where('firebase_uid', $firebaseUid)
            ->where('occurred_on', '<', $day)
            ->orderByDesc('occurred_on')
            ->first();

        $priorBalance = $previous?->balance;
        $delta = $priorBalance === null ? 0 : $balance - $priorBalance;

        if ($priorBalance !== null && $delta === 0) {
            return 'unchanged';
        }

        CreditTransaction::query()->updateOrCreate(
            [
                'firebase_uid' => $firebaseUid,
                'statement_month' => $month,
                'occurred_on' => $day,
            ],
            [
                'points_delta' => $delta,
                'balance' => $balance,
                'description' => $priorBalance === null
                    ? 'Opening balance'
                    : ($delta > 0 ? 'Credits added' : 'Credits used'),
            ]
        );

        return 'recorded';
    }

    public function timezone(): string
    {
        return (string) config('subscriber_points.sync_timezone', 'Europe/London');
    }

    /**
     * Monthly plans renew on the start-day each month. Annual plans renew on that month and day.
     * The expiration date is also a renewal day when RevenueCat has already moved it to today.
     */
    private function renewsOn(AppUser $user, CarbonInterface $asOf): bool
    {
        $plan = SubscriptionPlan::fromUser($user);
        $tz = $this->timezone();
        $day = $asOf->copy()->timezone($tz)->startOfDay();

        if ($plan->expiresAt?->copy()->timezone($tz)->isSameDay($day)) {
            return true;
        }

        $start = $plan->startedAt?->copy()->timezone($tz)->startOfDay();
        if ($start === null || $day->lessThanOrEqualTo($start)) {
            return false;
        }

        if ($day->day !== min($start->day, $day->daysInMonth)) {
            return false;
        }

        if (strcasecmp($plan->period, 'Annual') === 0) {
            return $day->month === $start->month;
        }

        return true;
    }

    private function firebaseUid(AppUser $user): string
    {
        $tags = is_array($user->tags) ? $user->tags : [];

        return (string) ($tags['firebase_uid'] ?? $user->user_id ?? '');
    }
}
