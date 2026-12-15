<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreviewAudienceUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_search_scopes_to_segment_intersection(): void
    {
        AppUser::query()->create([
            'name' => 'In Segment',
            'user_id' => 'user-in',
            'onesignal_id' => 'os-in',
            'platform' => 'ios',
            'tags' => ['bs_email' => 'in@example.com'],
        ]);
        AppUser::query()->create([
            'name' => 'Out Segment',
            'user_id' => 'user-out',
            'onesignal_id' => 'os-out',
            'platform' => 'android',
            'tags' => ['bs_email' => 'out@example.com'],
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('users.search', [
                'target_mode' => 'segments',
                'segment_keys' => ['platform_ios'],
                'limit' => 25,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.name', 'In Segment');
    }

    public function test_message_preview_respects_segment_scope_for_user_id(): void
    {
        AppUser::query()->create([
            'name' => 'Scoped In',
            'user_id' => 'user-scoped-in',
            'onesignal_id' => 'os-scoped-in',
            'platform' => 'ios',
            'tags' => [],
        ]);
        $out = AppUser::query()->create([
            'name' => 'Scoped Out',
            'user_id' => 'user-scoped-out',
            'onesignal_id' => 'os-scoped-out',
            'platform' => 'android',
            'tags' => [],
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('message.preview'), [
                'channel' => 'email',
                'target_mode' => 'segments',
                'segment_keys' => ['platform_ios'],
                'user_id' => $out->id,
                'subject' => 'Hi {{ name }}',
                'body' => 'Body',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Scoped In');
    }
}
