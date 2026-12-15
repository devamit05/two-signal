<?php

namespace Tests\Unit;

use App\Models\AppUser;
use App\Support\SegmentCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SegmentCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_time_window_keys_are_local_activity_segments(): void
    {
        $joined = SegmentCatalog::find('first_seen:<36');
        $this->assertNotNull($joined);
        $this->assertSame('Activity', $joined['group']);
        $this->assertSame('Joined last 36 hours', $joined['label']);

        $inactive = SegmentCatalog::find('last_seen:>168');
        $this->assertNotNull($inactive);
        $this->assertSame('Inactive for 7 days', $inactive['label']);
    }

    public function test_first_seen_window_matches_local_users(): void
    {
        AppUser::query()->create([
            'name' => 'New iOS',
            'user_id' => 'ios_new',
            'onesignal_id' => 'os_new',
            'platform' => 'ios',
            'first_seen' => now()->subHours(10),
            'last_seen' => now()->subHour(),
        ]);
        AppUser::query()->create([
            'name' => 'Old iOS',
            'user_id' => 'ios_old',
            'onesignal_id' => 'os_old',
            'platform' => 'ios',
            'first_seen' => now()->subDays(10),
            'last_seen' => now()->subHour(),
        ]);
        AppUser::query()->create([
            'name' => 'New Android',
            'user_id' => 'and_new',
            'onesignal_id' => 'os_and',
            'platform' => 'android',
            'first_seen' => now()->subHours(8),
            'last_seen' => now()->subHour(),
        ]);

        $ids = SegmentCatalog::resolveIntersectionOneSignalIds(['platform_ios', 'first_seen:<36']);

        $this->assertSame(['os_new'], $ids);
        $this->assertSame(1, SegmentCatalog::intersectionCount(['platform_ios', 'first_seen:<36']));
        $this->assertSame(
            'Platform: iOS and Activity: Joined last 36 hours',
            SegmentCatalog::audienceLabel(['platform_ios', 'first_seen:<36'])
        );
    }
}
