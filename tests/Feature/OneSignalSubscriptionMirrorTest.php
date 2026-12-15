<?php

namespace Tests\Feature;

use App\Models\AudienceMember;
use App\Models\LocalAudience;
use App\Models\OnesignalSubscription;
use App\Models\User;
use App\Services\OneSignalSubscriptionMirror;
use App\Support\OneSignalNamedUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalSubscriptionMirrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(storage_path('app/cache/onesignal-subscriptions-export.csv'));
    }

    public function test_import_stores_created_at_as_utc_even_on_dst_gap_days(): void
    {
        config(['app.timezone' => 'Europe/London']);

        $dir = storage_path('app/cache');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/test-mirror-dst.csv';
        file_put_contents($path, implode("\n", [
            'id,external_user_id,tags,created_at',
            'player-dst,firebase-dst,"{""bs_first_name"":""Andrew""}",2025-03-30 01:44:35',
        ]));

        $stats = app(OneSignalSubscriptionMirror::class)->importFromExportPath($path, incremental: false);

        $this->assertSame(1, $stats['inserted']);
        $row = OnesignalSubscription::query()->where('onesignal_player_id', 'player-dst')->first();
        $this->assertNotNull($row);
        $this->assertSame('2025-03-30 01:44:35', $row->subscription_created_at?->copy()->utc()->format('Y-m-d H:i:s'));

        @unlink($path);
    }

    public function test_full_sync_skips_duplicate_player_ids_in_one_export(): void
    {
        $dir = storage_path('app/cache');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/test-mirror-dupes.csv';
        file_put_contents($path, implode("\n", [
            'id,external_user_id,tags,created_at',
            'player-dup,firebase-dup,"{""bs_first_name"":""Sam""}",2025-11-24 01:21:49',
            'player-dup,firebase-dup,"{""onboarded"":""true""}",2025-11-24 01:21:49',
        ]));

        $stats = app(OneSignalSubscriptionMirror::class)->importFromExportPath($path, incremental: false);

        $this->assertSame(1, $stats['inserted']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(1, OnesignalSubscription::query()->count());

        @unlink($path);
    }

    public function test_incremental_sync_only_inserts_new_player_ids(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-old',
            'external_user_id' => 'firebase-old',
            'tags' => ['bs_first_name' => 'Tim'],
            'display_name' => 'Tim Old',
            'first_synced_at' => now()->subDay(),
            'last_synced_at' => now()->subDay(),
        ]);

        $csv = implode("\n", [
            'id,external_user_id,tags',
            'player-old,firebase-old,"{""bs_first_name"":""Tim""}"',
            'player-new,firebase-new,"{""bs_first_name"":""Tim""}"',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/mirror.csv']),
            'exports.example/*' => Http::response($csv),
        ]);

        $stats = app(OneSignalSubscriptionMirror::class)->incrementalSync();

        $this->assertSame(1, $stats['inserted']);
        $this->assertSame(2, OnesignalSubscription::query()->count());
    }

    public function test_name_segment_resolve_reads_from_mirror_without_rescanning_export(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
        ]);

        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-tim',
            'external_user_id' => 'firebase-tim',
            'tags' => ['bs_first_name' => 'Tim', 'bs_name' => 'Tim Mirror'],
            'display_name' => 'Tim Mirror',
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);

        Http::fake();

        $hits = app(OneSignalNamedUsers::class)->matchingSubscriptionsFromMirror([
            ['key' => 'name', 'value' => 'Tim'],
        ]);

        $this->assertCount(1, $hits);
        $this->assertSame('player-tim', $hits[0]['player_id']);
        Http::assertNothingSent();
    }

    public function test_refreshing_a_name_audience_uses_the_existing_mirror_without_calling_onesignal(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
        ]);

        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-tim',
            'external_user_id' => 'firebase-tim',
            'tags' => ['bs_first_name' => 'Tim', 'bs_name' => 'Tim Mirror'],
            'display_name' => 'Tim Mirror',
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);
        $audience = LocalAudience::query()->create([
            'name' => 'Named Tim',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Tim']],
        ]);

        Http::fake();

        $this->artisan('segments:refresh-members', ['audience' => $audience->id])
            ->assertSuccessful();

        $this->assertSame(1, AudienceMember::query()
            ->where('local_audience_id', $audience->id)
            ->count());
        Http::assertNothingSent();
    }

    public function test_refresh_button_loads_the_mirror_match_in_the_same_request(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'revenuecat.project_id' => 'proj',
            'revenuecat.api_key' => 'sk_test',
        ]);

        OnesignalSubscription::query()->create([
            'onesignal_player_id' => 'player-tim',
            'external_user_id' => 'firebase-tim',
            'tags' => ['bs_first_name' => 'Tim', 'bs_name' => 'Tim Mirror'],
            'display_name' => 'Tim Mirror',
            'first_synced_at' => now(),
            'last_synced_at' => now(),
        ]);
        $audience = LocalAudience::query()->create([
            'name' => 'Named Tim',
            'segment_keys' => ['all'],
            'tag_filters' => [['key' => 'name', 'value' => 'Tim']],
        ]);

        Http::fake();

        $this->actingAs(User::factory()->create())
            ->post(route('segments.local.refresh', $audience))
            ->assertRedirect(route('segments.members', ['audience' => $audience->id]))
            ->assertSessionHas('success', '1 person loaded from the local mirror.');

        $this->assertSame(1, $audience->members()->count());
        Http::assertNothingSent();
    }

    public function test_import_stores_push_permission_and_invalid_tokens(): void
    {
        $dir = storage_path('app/cache');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/test-mirror-delivery.csv';
        file_put_contents($path, implode("\n", [
            'id,external_user_id,tags,invalid_identifier,notification_types,device_type',
            'player-tim,firebase-tim,"{""bs_first_name"":""Tim""}",true,,0',
            'player-mail,firebase-mail,"{""email"":""ada@example.com""}",false,-2,11',
        ]));

        app(OneSignalSubscriptionMirror::class)->importFromExportPath($path, incremental: false);

        $push = OnesignalSubscription::query()->where('onesignal_player_id', 'player-tim')->first();
        $email = OnesignalSubscription::query()->where('onesignal_player_id', 'player-mail')->first();
        $this->assertNotNull($push);
        $this->assertNotNull($email);
        $this->assertSame(1, (int) $push->getAttributes()['invalid_identifier']);
        $this->assertNull($push->getAttributes()['notification_types']);
        $this->assertSame(0, (int) $push->getAttributes()['device_type']);
        $this->assertSame(0, (int) $email->getAttributes()['invalid_identifier']);
        $this->assertSame(-2, (int) $email->getAttributes()['notification_types']);
        $this->assertSame(11, (int) $email->getAttributes()['device_type']);

        @unlink($path);
    }
}
