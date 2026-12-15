<?php

namespace App\Console\Commands;

use App\Services\JourneyRunner;
use Illuminate\Console\Command;

class JourneysRun extends Command
{
    protected $signature = 'journeys:run';

    protected $description = 'Advance due journey enrollments';

    public function handle(JourneyRunner $runner): int
    {
        $count = $runner->runDue();
        $this->info('Advanced '.$count.' enrollment(s).');

        return self::SUCCESS;
    }
}
