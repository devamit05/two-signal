<?php

namespace App\Console\Commands;

use App\Services\RevenueCatService;
use App\Services\SubscriberRevenueCatSync;
use Illuminate\Console\Command;

class SyncSubscribersFromRevenueCat extends Command
{
    protected $signature = 'revenuecat:sync-subscribers
                            {--user= : Only this firebase uid / user_id}
                            {--dry-run : Call RevenueCat but do not write app_users}
                            {--is-subscriber-column : Only users with is_subscriber = true (not tag-inferred)}';

    protected $description = 'Fetch subscription tenure from RevenueCat for local subscribers only';

    public function handle(RevenueCatService $revenueCat, SubscriberRevenueCatSync $sync): int
    {
        if (! $revenueCat->isConfigured()) {
            $this->error('RevenueCat is not configured.');

            return self::FAILURE;
        }

        $stats = $sync->sync(
            onlyUserId: $this->option('user') ?: null,
            dryRun: (bool) $this->option('dry-run'),
            isSubscriberColumnOnly: (bool) $this->option('is-subscriber-column'),
        );

        $this->table(['Metric', 'Count'], [
            ['Checked (local subscribers)', $stats['checked']],
            ['Updated', $stats['updated']],
            ['Unchanged', $stats['skipped']],
            ['Unresolved', $stats['unresolved']],
        ]);

        $rows = array_values(array_filter(
            $stats['rows'],
            fn (array $row) => ($row['status'] ?? '') !== 'skipped'
        ));

        if ($rows !== []) {
            $this->newLine();
            $this->table(
                ['Status', 'User ID', 'Email', 'Months', 'Started', 'RevenueCat ID', 'Note'],
                array_map(fn (array $row) => [
                    $row['status'] ?? '',
                    $row['user_id'] ?? '',
                    $row['email'] ?? '',
                    $row['subscription_months'] ?? '',
                    $row['subscription_started'] ?? '',
                    $row['revenuecat_id'] ?? '',
                    $row['error'] ?? '',
                ], $rows)
            );
        }

        return self::SUCCESS;
    }
}
