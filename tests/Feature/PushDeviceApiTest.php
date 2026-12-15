<?php

namespace Tests\Feature;

use App\Contracts\VerifiesFirebaseIdTokens;
use App\Exceptions\FirebaseIdTokenException;
use App\Models\AppUser;
use App\Models\PushDelivery;
use App\Models\PushDevice;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PushDeviceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_register_links_the_app_user_and_hides_the_token(): void
    {
        $user = $this->appUser('firebase-1', 'rc-1');
        $this->actingAsFirebase('firebase-1');

        $response = $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())
            ->assertOk()
            ->assertJson([
                'app_user_id' => $user->id,
                'firebase_uid' => 'firebase-1',
            ]);

        $this->assertStringNotContainsString('fcm-token-1', $response->getContent());
        $this->assertDatabaseHas('push_devices', [
            'token' => 'fcm-token-1',
            'app_user_id' => $user->id,
            'platform' => 'ios',
            'permission_status' => 'authorized',
        ]);
    }

    public function test_register_links_by_revenuecat_id_when_the_firebase_user_is_new(): void
    {
        $user = $this->appUser('someone-else', 'rc-1');
        $this->actingAsFirebase('firebase-new');

        $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())
            ->assertOk()
            ->assertJsonPath('app_user_id', $user->id);
    }

    public function test_register_leaves_the_device_unlinked_when_no_app_user_matches(): void
    {
        $this->actingAsFirebase('firebase-anon');

        $this->postJson('/api/push/devices', $this->devicePayload('rc-anon'), $this->bearer())
            ->assertOk()
            ->assertJsonPath('app_user_id', null);

        $this->assertDatabaseHas('push_devices', [
            'firebase_uid' => 'firebase-anon',
            'app_user_id' => null,
        ]);
    }

    public function test_register_refreshes_the_same_token_and_clears_a_sign_out(): void
    {
        $this->actingAsFirebase('firebase-1');
        $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())->assertOk();

        PushDevice::query()->where('token', 'fcm-token-1')->update([
            'disabled_at' => now(),
            'disabled_reason' => 'signed_out',
        ]);

        $this->postJson('/api/push/devices', $this->devicePayload(appVersion: '4.5.0'), $this->bearer())
            ->assertOk();

        $this->assertSame(1, PushDevice::query()->count());
        $device = PushDevice::query()->first();
        $this->assertSame('4.5.0', $device->app_version);
        $this->assertNull($device->disabled_at);
        $this->assertNull($device->disabled_reason);
    }

    public function test_register_rejects_a_token_owned_by_another_firebase_user(): void
    {
        $this->actingAsFirebase('firebase-1');
        $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())->assertOk();

        $this->actingAsFirebase('firebase-2');
        $this->postJson('/api/push/devices', $this->devicePayload('rc-2'), $this->bearer())
            ->assertNotFound();

        $this->assertSame('firebase-1', PushDevice::query()->first()->firebase_uid);
    }

    public function test_unregister_disables_the_device(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10T10:00:00Z'));
        $this->actingAsFirebase('firebase-1');
        $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())->assertOk();

        $this->deleteJson('/api/push/devices', [
            'token' => 'fcm-token-1',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertOk();

        $device = PushDevice::query()->first();
        $this->assertSame('signed_out', $device->disabled_reason);
        $this->assertNotNull($device->disabled_at);
    }

    public function test_unregister_does_not_reveal_another_users_device(): void
    {
        $this->actingAsFirebase('firebase-1');
        $this->postJson('/api/push/devices', $this->devicePayload(), $this->bearer())->assertOk();

        $this->actingAsFirebase('firebase-2');
        $this->deleteJson('/api/push/devices', [
            'token' => 'fcm-token-1',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertNotFound();

        $this->assertNull(PushDevice::query()->first()->disabled_at);
    }

    public function test_opened_event_records_the_first_click_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10T10:00:00Z'));
        $this->actingAsFirebase('firebase-1');
        $delivery = $this->deliveryFor('firebase-1', 'rc-1');

        $this->postJson('/api/push/events', [
            'delivery_id' => $delivery->id,
            'event' => 'opened',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertOk();

        $this->assertSame('2026-12-10 10:00:00', $delivery->refresh()->clicked_at?->utc()->format('Y-m-d H:i:s'));

        Carbon::setTestNow(Carbon::parse('2026-12-10T11:00:00Z'));
        $this->postJson('/api/push/events', [
            'delivery_id' => $delivery->id,
            'event' => 'opened',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertOk();

        $this->assertSame('2026-12-10 10:00:00', $delivery->refresh()->clicked_at?->utc()->format('Y-m-d H:i:s'));
    }

    public function test_received_event_records_acceptance_from_the_app(): void
    {
        $this->actingAsFirebase('firebase-1');
        $delivery = $this->deliveryFor('firebase-1', 'rc-1');

        $this->postJson('/api/push/events', [
            'delivery_id' => $delivery->id,
            'event' => 'received',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertOk();

        $this->assertNotNull($delivery->refresh()->received_at);
    }

    public function test_event_for_another_users_delivery_is_not_found(): void
    {
        $this->actingAsFirebase('firebase-1');
        $delivery = $this->deliveryFor('firebase-1', 'rc-1');

        $this->actingAsFirebase('firebase-2');
        $this->postJson('/api/push/events', [
            'delivery_id' => $delivery->id,
            'event' => 'opened',
            'revenuecat_id' => 'rc-1',
        ], $this->bearer())->assertNotFound();

        $this->assertNull($delivery->refresh()->clicked_at);
    }

    public function test_missing_bearer_token_is_unauthorized(): void
    {
        $this->postJson('/api/push/devices', $this->devicePayload())->assertUnauthorized();
    }

    public function test_push_api_is_unavailable_until_the_firebase_project_is_configured(): void
    {
        config(['push.firebase.project_id' => '']);

        $this->postJson('/api/push/devices', $this->devicePayload(), [
            'Authorization' => 'Bearer not-a-jwt',
        ])->assertStatus(503)->assertJson(['error' => 'Push API is not configured.']);
    }

    public function test_invalid_firebase_token_is_unauthorized(): void
    {
        config(['push.firebase.project_id' => 'bricksearch']);

        $this->postJson('/api/push/devices', $this->devicePayload(), [
            'Authorization' => 'Bearer not-a-jwt',
        ])->assertUnauthorized();
    }

    public function test_register_requires_the_device_fields(): void
    {
        $this->actingAsFirebase('firebase-1');

        $this->postJson('/api/push/devices', [], $this->bearer())
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'token' => 'The token field is required.',
                'platform' => 'The platform field is required.',
                'permission_status' => 'The permission status field is required.',
                'revenuecat_id' => 'The revenuecat id field is required.',
            ]);
    }

    public function test_register_rejects_an_unknown_platform(): void
    {
        $this->actingAsFirebase('firebase-1');

        $this->postJson('/api/push/devices', $this->devicePayload(platform: 'web'), $this->bearer())
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'platform' => 'The selected platform is invalid.',
            ]);
    }

    public function test_push_api_rate_limit_rejects_the_second_request(): void
    {
        RateLimiter::for('push-api', fn () => Limit::perMinute(1)->by('push-api-test'));

        $this->postJson('/api/push/devices', $this->devicePayload())->assertUnauthorized();
        $this->postJson('/api/push/devices', $this->devicePayload())->assertStatus(429);
    }

    /**
     * @return array<string, string>
     */
    private function bearer(): array
    {
        return ['Authorization' => 'Bearer good-token'];
    }

    private function actingAsFirebase(string $uid): void
    {
        $this->app->instance(VerifiesFirebaseIdTokens::class, new class($uid) implements VerifiesFirebaseIdTokens
        {
            public function __construct(private string $uid) {}

            public function subject(string $jwt): string
            {
                if ($jwt !== 'good-token') {
                    throw new FirebaseIdTokenException('Unauthorized');
                }

                return $this->uid;
            }
        });
    }

    private function appUser(string $firebaseUid, string $revenueCatId): AppUser
    {
        return AppUser::query()->create([
            'user_id' => $firebaseUid,
            'revenuecat_id' => $revenueCatId,
            'name' => 'Ada',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function devicePayload(string $revenueCatId = 'rc-1', string $appVersion = '4.4.4', string $platform = 'ios'): array
    {
        return [
            'token' => 'fcm-token-1',
            'platform' => $platform,
            'app_version' => $appVersion,
            'locale' => 'en-GB',
            'permission_status' => 'authorized',
            'revenuecat_id' => $revenueCatId,
        ];
    }

    private function deliveryFor(string $firebaseUid, string $revenueCatId): PushDelivery
    {
        $device = PushDevice::query()->create([
            'revenuecat_id' => $revenueCatId,
            'firebase_uid' => $firebaseUid,
            'platform' => 'ios',
            'token' => 'fcm-token-'.$firebaseUid,
            'permission_status' => 'authorized',
            'last_seen_at' => now(),
        ]);

        return PushDelivery::query()->create([
            'push_device_id' => $device->id,
            'status' => 'accepted',
        ]);
    }
}
