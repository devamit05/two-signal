<?php

namespace App\Console\Commands;

use App\Services\StudPointTransactionSync;
use Illuminate\Console\Command;

class SyncStudPointTransactions extends Command
{
    protected $signature = 'credits:sync-stud-transactions
                            {--user= : Only this firebase uid}';

    protected $description = 'Store BrickSearch stud-point transactions and write this month’s changes onto audience members';

    public function handle(StudPointTransactionSync $sync): int
    {
        $stats = $sync->syncAudienceMonth($this->option('user') ?: null);

        $this->table(['Metric', 'Count'], [
            ['Members', $stats['members']],
            ['Transactions fetched', $stats['fetched']],
            ['Transactions stored', $stats['stored']],
        ]);

        return self::SUCCESS;
    }
}
