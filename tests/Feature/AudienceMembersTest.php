<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\LocalAudience;
use App\Models\OnesignalSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AudienceMembersTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_browse_audience_members(): void
    {
        $this->get(route('segments.members'))
            ->assertRedirect(route('login'));
    }

    public function test_saved_audience_lists_matching_people_and_search_narrows_them(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        AppUser::query()->create([
            'name' => 'Peter Parker',
            'user_id' => 'peter-1',
            'onesignal_id' => 'os-peter',
            'tags' => ['name' => 'Peter'],
            'last_seen' => now(),
        ]);
        AppUser::query()->create([
            'name' => 'Paul',
            'user_id' => 'paul-1',
            'onesignal_id' => 'os-paul',
            'tags' => ['name' => 'Paul'],
            'last_seen' => now()->subDay(),
        ]);
        AppUser::query()->create([
            'name' => 'Peter No Player',
            'user_id' => 'peter-2',
            'onesignal_id' => null,
            'tags' => ['name' => 'Peter'],
        ]);

        $audience = LocalAudience::query()->create([
            'name' => 'Named Peter',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Peter']],
        ]);
        $audience->members()->create([
            'display_name' => 'Peter Parker',
            'firebase_uid' => 'peter-1',
            'onesignal_player_id' => 'os-peter',
            'tags' => ['name' => 'Peter'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id]))
            ->assertOk()
            ->assertSee('Named Peter')
            ->assertSee('Peter Parker')
            ->assertSee('name=Peter')
            ->assertSee('Push ready')
            ->assertSee('No email')
            ->assertDontSee('Paul')
            ->assertDontSee('Peter No Player');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', [
                'audience' => $audience->id,
                'q' => 'os-peter',
            ]))
            ->assertOk()
            ->assertSee('Peter Parker')
            ->assertDontSee('Paul');
    }

    public function test_tag_filter_query_lists_entrants_without_a_saved_audience(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        AppUser::query()->create([
            'name' => 'Entrant',
            'user_id' => 'entrant-1',
            'onesignal_id' => 'os-entrant',
            'tags' => ['name' => 'Peter'],
            'last_seen' => now(),
        ]);
        AppUser::query()->create([
            'name' => 'Someone else',
            'user_id' => 'other-1',
            'onesignal_id' => 'os-other',
            'tags' => ['name' => 'Mary'],
            'last_seen' => now(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', [
                'tag_filters' => [['key' => 'name', 'value' => 'Peter']],
            ]))
            ->assertOk()
            ->assertSee('Entrant')
            ->assertDontSee('Someone else');
    }

    public function test_unsaved_name_list_asks_you_to_save_before_calling_onesignal(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
        ]);
        Http::fake();

        AppUser::query()->create([
            'name' => 'Tim',
            'user_id' => 'firebase-tim',
            'onesignal_id' => 'os-tim',
            'tags' => ['name' => 'Tim'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', [
                'tag_filters' => [['key' => 'name', 'value' => 'Tim']],
            ]))
            ->assertOk()
            ->assertSee('Save this audience first')
            ->assertDontSee('firebase-tim');

        Http::assertNothingSent();
    }

    public function test_onesignal_segment_explains_that_members_are_not_listed_locally(): void
    {
        AppUser::query()->create([
            'name' => 'Peter Parker',
            'user_id' => 'peter-1',
            'onesignal_id' => 'os-peter',
            'tags' => ['name' => 'Peter'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['segment_keys' => ['onesignal:UK']]))
            ->assertOk()
            ->assertSee('Membership stays in OneSignal')
            ->assertDontSee('Peter Parker');
    }

    public function test_refreshed_audience_shows_stored_currency(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        $audience = LocalAudience::query()->create([
            'name' => 'Named Peter',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Peter']],
        ]);
        $audience->members()->create([
            'display_name' => 'Peter Parker',
            'firebase_uid' => 'peter-1',
            'onesignal_player_id' => 'os-peter',
            'currency' => 'USD',
            'tags' => ['name' => 'Peter', 'country' => 'US'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id]))
            ->assertOk()
            ->assertSee('Currency')
            ->assertSee('USD')
            ->assertSee('Peter Parker');
    }

    public function test_member_badges_follow_email_and_push_opt_out(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        $audience = LocalAudience::query()->create([
            'name' => 'Named Tim',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Tim']],
        ]);
        $audience->members()->create([
            'display_name' => 'Tim Doel',
            'firebase_uid' => 'firebase-tim',
            'onesignal_player_id' => 'player-tim',
            'tags' => ['name' => 'Tim Doel', 'bs_email' => 'timdoel85@googlemail.com'],
        ]);
        $audience->members()->create([
            'display_name' => 'Ada Email',
            'firebase_uid' => 'firebase-ada',
            'onesignal_player_id' => 'player-ada',
            'tags' => ['name' => 'Ada Email', 'bs_email' => 'ada@example.com', 'email_opt_out' => 'true'],
        ]);
        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-tim',
            'external_user_id' => 'firebase-tim',
            'tags' => ['name' => 'Tim Doel'],
            'invalid_identifier' => true,
            'notification_types' => null,
            'device_type' => 0,
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);
        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-ada-email',
            'external_user_id' => 'firebase-ada',
            'tags' => ['email' => 'ada@example.com'],
            'invalid_identifier' => false,
            'notification_types' => -2,
            'device_type' => 11,
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id]))
            ->assertOk()
            ->assertSee('Email ready')
            ->assertSee('Push opted out')
            ->assertSee('Email opted out')
            ->assertSee('No push')
            ->assertDontSee('Push ready');
    }

    public function test_user_list_and_profile_show_channel_badges(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        $user = AppUser::query()->create([
            'name' => 'Tim Doel',
            'user_id' => 'firebase-tim',
            'onesignal_id' => 'player-tim',
            'tags' => ['bs_email' => 'timdoel85@googlemail.com'],
            'last_seen' => now(),
        ]);
        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-tim',
            'external_user_id' => 'firebase-tim',
            'tags' => ['bs_email' => 'timdoel85@googlemail.com'],
            'invalid_identifier' => true,
            'notification_types' => null,
            'device_type' => 0,
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Email ready')
            ->assertSee('Push opted out');

        $this->actingAs(User::factory()->create())
            ->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('Email ready')
            ->assertSee('Push opted out');
    }
}
