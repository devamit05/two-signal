<?php

namespace App\Console\Commands;

use App\Services\RevenueCatService;
use App\Services\SubscriptionHistoryService;
use Illuminate\Console\Command;

class BackfillSubscriptions extends Command
{
    protected $signature = 'subscriptions:backfill
                            {--user= : Only this firebase uid / user_id}
                            {--dry-run : Read RevenueCat but do not write}
                            {--only-missing : Skip users who already have a subscription record}
                            {--emit-events : Also queue outbound events for newly discovered periods}';

    protected $description = 'Backfill subscription history from RevenueCat for existing app users';

    public function handle(RevenueCatService $revenueCat, SubscriptionHistoryService $history): int
    {
        if (! $revenueCat->isConfigured()) {
            $this->error('RevenueCat is not configured.');

            return self::FAILURE;
        }

        $stats = $history->backfill(
            onlyUserId: $this->option('user') ?: null,
            dryRun: (bool) $this->option('dry-run'),
            onlyMissing: (bool) $this->option('only-missing'),
            emitEvents: (bool) $this->option('emit-events'),
        );

        $this->table(['Metric', 'Count'], [
            ['Checked', $stats['checked']],
            ['Updated', $stats['updated']],
            ['Unchanged', $stats['skipped']],
            ['Unresolved', $stats['unresolved']],
            ['Flagged for reconciliation', $stats['flagged']],
        ]);

        $rows = array_values(array_filter(
            $stats['rows'],
            fn (array $row) => ($row['status'] ?? '') !== 'skipped' || ! empty($row['flagged'])
        ));

        if ($rows !== []) {
            $this->newLine();
            $this->table(
                ['Status', 'User ID', 'Months', 'Started', 'Flagged', 'Note'],
                array_map(fn (array $row) => [
                    $row['status'] ?? '',
                    $row['user_id'] ?? '',
                    $row['subscription_months'] ?? '',
                    $row['subscription_started'] ?? '',
                    ! empty($row['flagged']) ? ($row['reconciliation_reason'] ?? 'yes') : '',
                    $row['error'] ?? '',
                ], $rows)
            );
        }

        return self::SUCCESS;
    }
}
