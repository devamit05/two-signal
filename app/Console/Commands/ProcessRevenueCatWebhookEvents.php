<?php

namespace App\Console\Commands;

use App\Services\SubscriptionHistoryService;
use Illuminate\Console\Command;

class ProcessRevenueCatWebhookEvents extends Command
{
    protected $signature = 'revenuecat:process-webhook-events';

    protected $description = 'Retry stored RevenueCat webhook events that have not been applied yet';

    public function handle(SubscriptionHistoryService $history): int
    {
        $stats = $history->processPendingWebhooks();

        $this->table(['Metric', 'Count'], [
            ['Processed', $stats['processed']],
            ['Unmatched', $stats['unmatched']],
            ['Ignored', $stats['ignored']],
            ['Errors', $stats['errors']],
        ]);

        return self::SUCCESS;
    }
}
