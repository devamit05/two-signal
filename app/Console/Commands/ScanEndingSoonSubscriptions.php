<?php

namespace App\Console\Commands;

use App\Services\SubscriptionHistoryService;
use Illuminate\Console\Command;

class ScanEndingSoonSubscriptions extends Command
{
    protected $signature = 'subscriptions:scan-ending-soon';

    protected $description = 'Queue subscription_ending_soon for monthly periods inside the reminder window';

    public function handle(SubscriptionHistoryService $history): int
    {
        $created = $history->scanEndingSoon();
        $this->info("Queued {$created} subscription_ending_soon event(s).");

        return self::SUCCESS;
    }
}
