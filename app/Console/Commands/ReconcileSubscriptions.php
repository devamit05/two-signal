<?php

namespace App\Console\Commands;

use App\Services\SubscriptionHistoryService;
use Illuminate\Console\Command;

class ReconcileSubscriptions extends Command
{
    protected $signature = 'subscriptions:reconcile';

    protected $description = 'Refresh stale subscriptions, retry webhooks, and catch missed lifecycle events';

    public function handle(SubscriptionHistoryService $history): int
    {
        $stats = $history->reconcile();

        $this->table(['Metric', 'Count'], [
            ['Webhooks processed', $stats['webhooks']['processed']],
            ['Webhooks unmatched', $stats['webhooks']['unmatched']],
            ['Subscribers refreshed', $stats['refreshed']],
            ['Refresh unresolved', $stats['unresolved']],
            ['Ending soon queued', $stats['ending_soon']],
            ['Retention elapsed queued', $stats['retention']],
        ]);

        return self::SUCCESS;
    }
}
