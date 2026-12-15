<?php

namespace App\Console\Commands;

use App\Services\CreditTransactionSync;
use Illuminate\Console\Command;

class SyncCreditTransactions extends Command
{
    protected $signature = 'credits:sync-transactions
                            {--user= : Only this firebase uid / user_id}';

    protected $description = 'Record this month’s stud-points balance changes in credit_transactions';

    public function handle(CreditTransactionSync $sync): int
    {
        $stats = $sync->syncMonth(onlyUserId: $this->option('user') ?: null);

        $this->table(['Metric', 'Count'], [
            ['Checked', $stats['checked']],
            ['Recorded', $stats['recorded']],
            ['Unchanged', $stats['unchanged']],
            ['Skipped', $stats['skipped']],
        ]);

        return self::SUCCESS;
    }
}
