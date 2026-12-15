<?php

namespace Tests\Unit;

use App\Support\LocalAudienceMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalAudienceMapperTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_maps_onesignal_region_and_platform_names(): void
    {
        $mapped = LocalAudienceMapper::localise(['onesignal:UK', 'iOS']);

        $this->assertSame(['platform_ios'], $mapped['segment_keys']);
        $this->assertSame([['key' => 'country', 'value' => 'GB']], $mapped['tag_filters']);
        $this->assertSame([], $mapped['unmapped']);
    }

    public function test_it_maps_combined_timed_names(): void
    {
        $mapped = LocalAudienceMapper::localise(['iOS · Joined last 36 hours']);

        $this->assertSame(['platform_ios', 'first_seen:<36'], $mapped['segment_keys']);
        $this->assertSame([], $mapped['tag_filters']);
    }

    public function test_it_keeps_existing_local_keys(): void
    {
        $mapped = LocalAudienceMapper::localise(['subscribers', 'platform_android']);

        $this->assertSame(['subscribers', 'platform_android'], $mapped['segment_keys']);
    }
}
