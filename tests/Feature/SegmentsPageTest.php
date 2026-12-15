<?php

namespace Tests\Feature;

use App\Models\LocalAudience;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SegmentsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_segments_index_loads_when_supabase_is_enabled_but_unreachable(): void
    {
        config([
            'supabase.enabled' => true,
            'supabase.connection' => 'supabase',
            'database.connections.supabase' => [
                'driver' => 'pgsql',
                'host' => '127.0.0.1',
                'port' => '1',
                'database' => 'postgres',
                'username' => 'postgres',
                'password' => 'invalid',
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'search_path' => 'public',
                'sslmode' => 'prefer',
            ],
        ]);

        LocalAudience::query()->create([
            'name' => 'Local UK',
            'segment_keys' => ['uk'],
            'tag_filters' => [],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.index'))
            ->assertOk()
            ->assertSee('Local UK');
    }

    public function test_saved_audience_members_page_does_not_error(): void
    {
        config(['supabase.enabled' => false]);

        $audience = LocalAudience::query()->create([
            'name' => 'Named Peter',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Peter']],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id]))
            ->assertOk()
            ->assertSee('Named Peter');
    }
}
