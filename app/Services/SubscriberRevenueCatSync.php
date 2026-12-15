<?php

namespace App\Services;

use App\Models\AppUser;

class SubscriberRevenueCatSync
{
    public function __construct(
        protected RevenueCatService $revenueCat,
        protected SubscriptionHistoryService $history,
    ) {}

    /**
     * @return array{
     *     checked: int,
     *     updated: int,
     *     skipped: int,
     *     unresolved: int,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function sync(
        ?string $onlyUserId = null,
        bool $dryRun = false,
        bool $isSubscriberColumnOnly = false,
    ): array {
        $stats = [
            'checked' => 0,
            'updated' => 0,
            'skipped' => 0,
            'unresolved' => 0,
            'rows' => [],
        ];

        if (! $this->revenueCat->isConfigured()) {
            return $stats;
        }

        $query = $isSubscriberColumnOnly
            ? AppUser::query()->where('is_subscriber', true)
            : AppUser::subscribers();

        if ($onlyUserId !== null && $onlyUserId !== '') {
            $query->where('user_id', $onlyUserId);
        }

        $query->orderBy('id')->chunkById(50, function ($users) use (&$stats, $dryRun) {
            /** @var AppUser $user */
            foreach ($users as $user) {
                $stats['checked']++;
                $row = $this->history->ingestFromApi($user, 'api_backfill', false, $dryRun);
                $stats['rows'][] = $row;

                match ($row['status'] ?? '') {
                    'updated' => $stats['updated']++,
                    'skipped' => $stats['skipped']++,
                    default => $stats['unresolved']++,
                };
            }
        });

        return $stats;
    }
}
