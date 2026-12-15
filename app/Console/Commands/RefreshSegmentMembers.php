<?php

namespace App\Console\Commands;

use App\Models\LocalAudience;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RefreshSegmentMembers extends Command
{
    protected $signature = 'segments:refresh-members {audience}';

    protected $description = 'Import a saved segment from OneSignal without blocking the browser';

    public function handle(): int
    {
        $audience = LocalAudience::query()->find($this->argument('audience'));
        $key = 'segment_refresh.'.($audience?->id ?? $this->argument('audience'));

        if ($audience === null) {
            Cache::put($key.'.status', 'failed', 600);
            Cache::put($key.'.message', 'That segment no longer exists.', 600);

            return self::FAILURE;
        }

        try {
            $resolved = $audience->refreshFromOneSignal();
            $count = (int) ($resolved['member_count'] ?? 0);
            Cache::put($key.'.message', $count.' '.str('person')->plural($count).' loaded.', 600);
            Cache::put($key.'.status', 'ready', 600);
        } catch (Throwable $e) {
            report($e);
            Cache::put($key.'.message', $e->getMessage() !== '' ? $e->getMessage() : 'Could not load this segment.', 600);
            Cache::put($key.'.status', 'failed', 600);
        }

        return self::SUCCESS;
    }
}
