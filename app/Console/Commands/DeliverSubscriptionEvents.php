<?php

namespace App\Console\Commands;

use App\Services\SubscriptionEventDispatcher;
use Illuminate\Console\Command;

class DeliverSubscriptionEvents extends Command
{
    protected $signature = 'subscriptions:deliver-events
                            {--retry-failed : Queue previously failed deliveries again}';

    protected $description = 'POST pending subscription events to the configured endpoint';

    public function handle(SubscriptionEventDispatcher $dispatcher): int
    {
        $stats = $dispatcher->deliverDue((bool) $this->option('retry-failed'));

        $this->table(['Metric', 'Count'], [
            ['Delivered', $stats['delivered']],
            ['Waiting to retry', $stats['pending']],
            ['Failed', $stats['failed']],
        ]);

        return self::SUCCESS;
    }
}
