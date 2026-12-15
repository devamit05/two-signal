<?php

namespace Tests\Unit;

use App\Models\OnesignalSubscription;
use App\Support\IndividualAudience;
use App\Support\OneSignalNamedUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndividualAudienceLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_find_by_lookup_does_not_hit_onesignal_for_partial_name(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        Http::fake();

        $this->assertNull(IndividualAudience::findByLookup('timdoe'));

        Http::assertNothingSent();
    }

    public function test_resolve_partial_name_does_not_import_or_scan_export(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        Http::fake();

        $resolved = IndividualAudience::resolve('timdoe', null);

        $this->assertNull($resolved['user']);
        $this->assertSame('No user found for “timdoe”.', $resolved['error']);
        Http::assertNothingSent();
    }

    public function test_search_by_text_uses_mirror_in_web_context(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/big.csv']),
            'exports.example/*' => Http::response("id,external_user_id,tags\n"),
        ]);

        $now = now();
        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-1',
            'external_user_id' => 'firebase-tim',
            'display_name' => 'Tim Doel',
            'tags' => ['bs_email' => 'tim@example.com'],
            'first_synced_at' => $now,
            'last_synced_at' => $now,
        ]);

        $hits = app(OneSignalNamedUsers::class)->searchByText('doel', 5);

        $this->assertCount(1, $hits);
        $this->assertSame('Tim Doel', $hits[0]['name']);
        Http::assertNothingSent();
    }

    public function test_view_user_or_null_returns_null_on_invalid_uuid_response(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['errors' => ['Given onesignal_id timdoe is not a valid uuid']], 400),
        ]);

        $result = app(\App\Services\OneSignalService::class)->viewUserOrNull('onesignal_id', 'timdoe');

        $this->assertNull($result);
    }
}
