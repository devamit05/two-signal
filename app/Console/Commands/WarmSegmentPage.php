<?php

namespace App\Console\Commands;

use App\Support\AppUserAudience;
use App\Support\OneSignalSegmentCatalog;
use App\Support\SegmentCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class WarmSegmentPage extends Command
{
    protected $signature = 'segments:warm-page';

    protected $description = 'Count local segments and cache the Segments page in the background';

    public function handle(): int
    {
        try {
            SegmentCatalog::tagKeys();
            SegmentCatalog::tagKeySamples();
            AppUserAudience::themes();
            Cache::put('segment_catalog.with_counts', SegmentCatalog::withCounts(), 600);
            OneSignalSegmentCatalog::tryAll();
            Cache::forget('segment_page.error');
        } catch (Throwable $e) {
            Cache::put('segment_page.error', $e->getMessage(), 600);
            report($e);
        } finally {
            Cache::forget('segment_page.warming');
        }

        return self::SUCCESS;
    }
}
