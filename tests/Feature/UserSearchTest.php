<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Models\LocalAudience;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_search_users(): void
    {
        $this->getJson(route('users.search', ['q' => 'tim']))
            ->assertRedirect(route('login'));
    }

    public function test_search_imports_from_audience_members_into_app_users(): void
    {
        config(['onesignal.app_id' => '', 'onesignal.rest_api_key' => '']);

        $audience = LocalAudience::query()->create([
            'name' => 'Test',
            'segment_keys' => ['all'],
            'tag_filters' => [],
        ]);

        $audience->members()->create([
            'firebase_uid' => 'firebase-andrew',
            'onesignal_player_id' => 'player-andrew',
            'display_name' => 'Andrew Tuft',
            'tags' => ['bs_email' => 'andrewtuft9@gmail.com', 'bs_name' => 'Andrew Tuft'],
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('users.search', ['q' => 'Andrew Tuft']))
            ->assertOk()
            ->assertJsonPath('users.0.name', 'Andrew Tuft')
            ->assertJsonPath('users.0.email', 'andrewtuft9@gmail.com');

        $this->assertDatabaseHas('app_users', [
            'user_id' => 'firebase-andrew',
            'name' => 'Andrew Tuft',
        ]);
    }

    public function test_search_imports_from_onesignal_export_when_not_local(): void
    {
        config([
            'onesignal.app_id' => 'app-test',
            'onesignal.rest_api_key' => 'key-test',
        ]);

        $csv = implode("\n", [
            'id,external_user_id,tags',
            'player-x,firebase-remote,"{""bs_name"":""Remote Person"",""bs_email"":""remote@example.com""}"',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/users.csv']),
            'exports.example/*' => Http::response($csv),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('users.search', ['q' => 'Remote Person']))
            ->assertOk()
            ->assertJsonPath('users.0.email', 'remote@example.com');

        $this->assertDatabaseHas('app_users', [
            'user_id' => 'firebase-remote',
        ]);
    }

    public function test_search_by_email_imports_via_revenuecat_and_onesignal(): void
    {
        config([
            'onesignal.app_id' => 'app-test',
            'onesignal.rest_api_key' => 'key-test',
            'onesignal.users_api_url' => 'https://api.onesignal.com',
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
        ]);

        Http::fake([
            'api.revenuecat.com/v2/projects/proj-1/customers?*search=andrewtuft9%40gmail.com*' => Http::response([
                'items' => [['id' => 'rc-andrew']],
            ]),
            'api.revenuecat.com/v2/projects/proj-1/customers/rc-andrew*' => Http::response([
                'id' => 'rc-andrew',
                'attributes' => ['items' => [
                    ['name' => '$email', 'value' => 'andrewtuft9@gmail.com'],
                    ['name' => 'onesignal_id', 'value' => 'player-andrew-rc'],
                    ['name' => 'firebase_uid', 'value' => 'firebase-andrew-rc'],
                    ['name' => 'bs_name', 'value' => 'Andrew Tuft'],
                ]],
                'subscriptions' => ['items' => []],
            ]),
            'api.revenuecat.com/v2/projects/proj-1/customers/firebase-andrew-rc*' => Http::response([
                'id' => 'rc-andrew',
                'attributes' => ['items' => [
                    ['name' => '$email', 'value' => 'andrewtuft9@gmail.com'],
                    ['name' => 'onesignal_id', 'value' => 'player-andrew-rc'],
                    ['name' => 'firebase_uid', 'value' => 'firebase-andrew-rc'],
                ]],
                'subscriptions' => ['items' => []],
            ]),
            'api.onesignal.com/*' => Http::response([
                'identity' => [
                    'onesignal_id' => 'player-andrew-rc',
                    'external_id' => 'firebase-andrew-rc',
                ],
                'properties' => [
                    'tags' => [
                        'bs_email' => 'andrewtuft9@gmail.com',
                        'bs_name' => 'Andrew Tuft',
                    ],
                ],
                'subscriptions' => [],
            ]),
            '*' => Http::response([], 404),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('users.search', ['q' => 'andrewtuft9@gmail.com']))
            ->assertOk()
            ->assertJsonPath('users.0.email', 'andrewtuft9@gmail.com')
            ->assertJsonPath('users.0.user_id', 'firebase-andrew-rc');

        $this->assertDatabaseHas('app_users', [
            'user_id' => 'firebase-andrew-rc',
            'onesignal_id' => 'player-andrew-rc',
            'revenuecat_id' => 'rc-andrew',
        ]);
    }

    public function test_empty_query_lists_local_users_only(): void
    {
        AppUser::query()->create([
            'name' => 'Local Only',
            'user_id' => 'local-1',
            'tags' => ['bs_email' => 'local@example.com'],
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('users.search'))
            ->assertOk()
            ->assertJsonPath('users.0.name', 'Local Only');
    }
}
