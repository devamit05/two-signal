<?php

namespace App\Console\Commands;

use App\Models\Deal;
use App\Models\DealRetailer;
use App\Services\Deals\JohnLewisDealFetcher;
use App\Services\Deals\LegoDealFetcher;
use App\Services\Deals\ZavviDealFetcher;
use Illuminate\Console\Command;
use Throwable;

class FetchDeals extends Command
{
    protected $signature = 'deals:fetch
                            {retailer? : lego | lego-us | john-lewis | zavvi | all}
                            {--seed-retailers : Ensure deal_retailers rows exist before fetch}';

    protected $description = 'Fetch retailer deals into the deals table (lego UK/US, john-lewis, zavvi)';

    public function handle(
        LegoDealFetcher $lego,
        JohnLewisDealFetcher $johnLewis,
        ZavviDealFetcher $zavvi,
    ): int {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        if ($this->option('seed-retailers') || DealRetailer::query()->count() === 0) {
            $this->seedRetailers();
        }

        $choice = strtolower(trim((string) ($this->argument('retailer') ?? 'all')));
        if ($choice === '') {
            $choice = 'all';
        }

        $map = [
            'lego' => fn () => $lego->fetch('lego'),
            'lego-us' => fn () => $lego->fetch('lego_us'),
            'lego_us' => fn () => $lego->fetch('lego_us'),
            'john-lewis' => fn () => $johnLewis->fetch(),
            'jl' => fn () => $johnLewis->fetch(),
            'zavvi' => fn () => $zavvi->fetch(),
        ];

        $targets = $choice === 'all'
            ? ['lego', 'lego-us', 'john-lewis', 'zavvi']
            : [$choice];

        $ok = true;

        foreach ($targets as $target) {
            if (! isset($map[$target])) {
                $this->error("Unknown retailer “{$target}”. Use: lego, lego-us, john-lewis, zavvi, all");
                $ok = false;
                continue;
            }

            $label = match ($target) {
                'jl' => 'john-lewis',
                'lego_us' => 'lego-us',
                default => $target,
            };
            $this->info("Fetching {$label}…");

            try {
                $stats = $map[$target]();
                $this->table(
                    ['Metric', 'Count'],
                    [
                        ['Fetched rows', $stats['fetched']],
                        ['Upserted', $stats['upserted']],
                        ['Skipped', $stats['skipped']],
                    ]
                );
            } catch (Throwable $e) {
                $ok = false;
                $this->error("{$label} failed: ".$e->getMessage());
            }
        }

        $removed = Deal::query()->where('discount', '<=', 0)->delete();
        if ($removed > 0) {
            $this->info("Removed {$removed} full-price deal(s) (0% discount).");
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function seedRetailers(): void
    {
        foreach (config('deals.retailers', []) as $retailer) {
            DealRetailer::query()->updateOrCreate(
                ['slug' => $retailer['slug']],
                [
                    'name' => $retailer['name'],
                    'api_id' => $retailer['api_id'],
                    'active' => true,
                ]
            );
        }

        $this->info('deal_retailers seeded (lego, lego-us, john-lewis, zavvi).');
    }
}
