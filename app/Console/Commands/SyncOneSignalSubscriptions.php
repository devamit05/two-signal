<?php

namespace App\Console\Commands;

use App\Services\OneSignalService;
use App\Services\OneSignalSubscriptionMirror;
use App\Support\LocalAudienceCompose;
use Illuminate\Console\Command;
use Throwable;

class SyncOneSignalSubscriptions extends Command
{
    protected $signature = 'onesignal:mirror-subscriptions
                            {--full : Download everyone and replace the local mirror}
                            {--incremental : Only add subscriptions not seen in the mirror yet (default when mirror exists)}';

    protected $description = 'Mirror OneSignal subscriptions locally so name segments refresh without re-scanning the export for every audience';

    public function handle(OneSignalService $oneSignal, OneSignalSubscriptionMirror $mirror): int
    {
        if (! $oneSignal->isConfigured()) {
            $this->error('OneSignal is not configured.');

            return self::FAILURE;
        }

        $full = (bool) $this->option('full');
        $incremental = (bool) $this->option('incremental');

        if (! $full && ! $incremental) {
            $full = ! $mirror->isReady();
            $incremental = ! $full;
        }

        if ($full && $incremental) {
            $this->error('Use either --full or --incremental, not both.');

            return self::FAILURE;
        }

        if ($incremental && ! $mirror->isReady()) {
            $this->warn('Mirror is empty — running a full sync first (use --full explicitly anytime).');
            $full = true;
            $incremental = false;
        }

        set_time_limit(0);

        try {
            $stats = $full ? $mirror->fullSync() : $mirror->incrementalSync();
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Count'],
            collect($stats)->map(fn ($value, $key) => [$key, $value])->values()->all()
        );

        $this->info($full
            ? 'Full OneSignal mirror sync complete.'
            : 'Incremental OneSignal mirror sync complete (new subscriptions only).');

        if ($full) {
            $refreshed = LocalAudienceCompose::refreshAllNameAudiences();
            if ($refreshed['refreshed'] > 0) {
                $this->info('Refreshed '.$refreshed['refreshed'].' saved name audience(s) into audience_members.');
            }
        }

        return self::SUCCESS;
    }
}
