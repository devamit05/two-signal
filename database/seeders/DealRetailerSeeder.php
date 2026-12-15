<?php

namespace Database\Seeders;

use App\Models\DealRetailer;
use Illuminate\Database\Seeder;

class DealRetailerSeeder extends Seeder
{
    public function run(): void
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
    }
}
