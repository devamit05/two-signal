<?php

namespace App\Console\Commands;

use App\Services\SubscriberPointsDispatcher;
use Illuminate\Console\Command;

class DispatchPendingPointsEvents extends Command
{
    protected $signature = 'points:dispatch-pending
                            {--limit=500 : Max pending events to process}
                            {--dry-run : Count pending rows without sending}';

    protected $description = 'Send balance tag updates and deposit pushes for points_credit_events.notify_pending';

    public function handle(SubscriberPointsDispatcher $dispatcher): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $pending = \App\Models\PointsCreditEvent::query()->pending()->count();
        $this->info($pending.' pending event(s)'.($dryRun ? ' (dry-run)' : '').'.');

        $stats = $dispatcher->dispatchPending($limit, $dryRun);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Processed', $stats['processed']],
                ['Sent', $stats['sent']],
                ['Failed', $stats['failed']],
                ['Skipped', $stats['skipped']],
            ]
        );

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
