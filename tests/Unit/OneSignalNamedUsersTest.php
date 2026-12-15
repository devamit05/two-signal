<?php

namespace Tests\Unit;

use App\Models\AppUser;
use App\Support\OneSignalNamedUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalNamedUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(storage_path('app/cache/onesignal-subscriptions-export.csv'));
    }

    public function test_name_tim_matches_bs_first_name_and_builds_member_rows(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        AppUser::query()->create([
            'name' => 'Tim Local',
            'user_id' => 'firebase-tim',
            'onesignal_id' => 'player-1',
        ]);
        AppUser::query()->create([
            'name' => 'Tim Two',
            'user_id' => 'firebase-tim2',
            'onesignal_id' => 'player-3',
        ]);
        AppUser::query()->create([
            'name' => 'Amy',
            'user_id' => 'firebase-amy',
            'onesignal_id' => 'player-2',
        ]);
        AppUser::query()->create([
            'name' => 'Tim Doel',
            'user_id' => 'firebase-doel',
            'onesignal_id' => 'player-6',
        ]);

        $csv = implode("\n", [
            'id,external_user_id,tags',
            'player-1,firebase-tim,"{""bs_first_name"":""Tim"",""bs_name"":""Tim Local""}"',
            'player-2,firebase-amy,"{""bs_first_name"":""Amy""}"',
            'player-3,firebase-tim2,"{""bs_first_name"":""Tim""}"',
            'player-4,firebase-missing,"{""bs_first_name"":""Tim""}"',
            'player-5,firebase-timothy,"{""bs_first_name"":""Timothy""}"',
            'player-6,firebase-doel,"{""bs_name"":""Tim Doel"",""display_name"":""Tim Doel""}"',
            'player-7,orphan,"{""name"":""get_started_clicked"",""bs_first_name"":""Tim""}"',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/tim.csv']),
            'exports.example/*' => Http::response($csv),
        ]);

        $result = app(OneSignalNamedUsers::class)->resolve(['all'], [['key' => 'name', 'value' => 'Tim']]);

        $this->assertSame(5, $result['onesignal_count']);
        $this->assertSame(5, $result['member_count']);
        $this->assertSame(4, AppUser::query()->count());
        $this->assertNull(AppUser::query()->where('user_id', 'firebase-missing')->first());

        $firebaseUids = array_column($result['members'], 'firebase_uid');
        $this->assertEqualsCanonicalizing(
            ['firebase-tim', 'firebase-tim2', 'firebase-doel', 'firebase-missing', 'orphan'],
            $firebaseUids
        );
    }

    public function test_segment_filter_uses_existing_app_users_without_creating_rows(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        AppUser::query()->create([
            'name' => 'Andrew Local',
            'user_id' => 'firebase-andrew',
            'onesignal_id' => 'old-player',
        ]);
        AppUser::query()->create([
            'name' => 'Andrew Cat',
            'user_id' => 'local-other',
            'revenuecat_id' => 'rc-andrew',
        ]);

        $csv = implode("\n", [
            'id,external_user_id,tags',
            'player-new,other-external,"{""bs_first_name"":""Andrew"",""firebase_uid"":""firebase-andrew""}"',
            'player-rc,,"{""bs_first_name"":""Andrew"",""revenuecat_id"":""rc-andrew""}"',
            'player-fresh,,"{""bs_first_name"":""Andrew"",""firebase_uid"":""firebase-new"",""revenuecat_id"":""rc-new""}"',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/andrew.csv']),
            'exports.example/*' => Http::response($csv),
        ]);

        $result = app(OneSignalNamedUsers::class)->resolve(['all'], [['key' => 'name', 'value' => 'Andrew']]);

        $this->assertSame(3, $result['member_count']);
        $this->assertSame(2, AppUser::query()->count());
        $this->assertSame('firebase-new', collect($result['members'])->firstWhere('onesignal_player_id', 'player-fresh')['firebase_uid'] ?? null);
    }

    public function test_matching_subscriptions_skips_generic_name_tag_without_bs_fields(): void
    {
        $matcher = app(OneSignalNamedUsers::class);
        $csv = implode("\n", [
            'id,external_user_id,tags',
            'p1,ext-1,"{""name"":""Tim""}"',
            'p2,ext-2,"{""name"":""get_started_clicked"",""bs_first_name"":""Tim""}"',
        ]);

        $hits = $matcher->matchingSubscriptions($csv, [['key' => 'name', 'value' => 'Tim']]);

        $this->assertCount(1, $hits);
        $this->assertSame('ext-2', $hits[0]['external_id']);
    }
}
