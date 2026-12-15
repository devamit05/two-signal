<?php

namespace Tests\Feature;

use App\Exceptions\FcmRequestException;
use App\Jobs\SendFcmChunk;
use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\PointsCreditEvent;
use App\Models\PushDelivery;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\Fcm\FcmClient;
use App\Services\SubscriberPointsDispatcher;
use App\Support\ChannelReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmPushSendTest extends TestCase
{
    use RefreshDatabase;

    private string $credentials;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        $exported = '';
        $this->assertTrue(openssl_pkey_export($key, $exported));
        $this->credentials = storage_path('framework/testing-fcm.json');
        file_put_contents($this->credentials, json_encode([
            'client_email' => 'fcm@test.iam.gserviceaccount.com',
            'private_key' => $exported,
        ]));

        config([
            'push.driver' => 'fcm',
            'push.firebase.project_id' => 'bricksearch',
            'push.firebase.credentials' => $this->credentials,
            'onesignal.app_id' => 'app-test',
            'onesignal.rest_api_key' => 'key-test',
            'onesignal.api_url' => 'https://onesignal.test/api/v1',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentials);
        parent::tearDown();
    }

    public function test_composer_sends_an_fcm_message_for_a_registered_device(): void
    {
        $user = $this->user('Tim Doel', 'firebase-tim');
        $device = $this->device($user, 'fcm-token-tim');
        $this->fakeFcm();

        $this->actingAs(User::factory()->create())
            ->post(route('push.store'), [
                'heading' => 'Hello',
                'body' => 'Just you',
                'target_mode' => 'individual',
                'individual_lookup' => 'firebase-tim',
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $sent = $this->fcmMessages();
        $this->assertCount(1, $sent);
        $this->assertSame('fcm-token-tim', $sent[0]['message']['token']);
        $this->assertSame('Hello', $sent[0]['message']['notification']['title']);
        $delivery = PushDelivery::query()->first();
        $this->assertSame($device->id, $delivery->push_device_id);
        $this->assertSame('accepted', $delivery->status);
        $this->assertSame((string) $delivery->id, $sent[0]['message']['data']['delivery_id']);
        $this->assertSame('sent', NotificationCampaign::query()->first()->status);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'onesignal.test'));
    }

    public function test_personalized_copy_is_rendered_per_device(): void
    {
        $tim = $this->user('Tim Doel', 'firebase-tim');
        $ada = $this->user('Ada Stone', 'firebase-ada');
        $this->device($tim, 'token-tim');
        $this->device($ada, 'token-ada');
        $this->fakeFcm();

        $this->actingAs(User::factory()->create())
            ->post(route('push.store'), [
                'heading' => 'Hello {{ name }}',
                'body' => 'Drop',
                'target_mode' => 'segments',
                'segment_keys' => ['all'],
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $titles = array_map(fn (array $body) => $body['message']['notification']['title'], $this->fcmMessages());
        sort($titles);
        $this->assertSame(['Hello Ada Stone', 'Hello Tim Doel'], $titles);
    }

    public function test_a_person_without_a_device_still_goes_through_onesignal(): void
    {
        $this->user('Tim Doel', 'firebase-tim', 'player-tim');
        $onesignal = [];
        Http::fake([
            'https://onesignal.test/*' => function ($request) use (&$onesignal) {
                $onesignal[] = $request->data();

                return Http::response(['id' => 'os-1', 'recipients' => 1]);
            },
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('push.store'), [
                'heading' => 'Hello',
                'body' => 'Old app',
                'target_mode' => 'individual',
                'individual_lookup' => 'firebase-tim',
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(['player-tim'], $onesignal[0]['include_player_ids']);
        $this->assertSame(0, PushDelivery::query()->count());
    }

    public function test_an_unregistered_token_is_disabled(): void
    {
        $user = $this->user('Tim Doel', 'firebase-tim');
        $device = $this->device($user, 'dead-token');
        $campaign = NotificationCampaign::query()->create([
            'channel' => 'push',
            'name' => 'Invalid',
            'heading' => 'Hi',
            'body' => 'Body',
            'audience' => 'test',
            'status' => 'queued',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 404,
                    'status' => 'NOT_FOUND',
                    'details' => [[
                        '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                        'errorCode' => 'UNREGISTERED',
                    ]],
                ],
            ], 404),
        ]);

        (new SendFcmChunk($campaign->id, [$device->id], 'Hi', 'Body'))->handle(app(FcmClient::class));

        $this->assertNotNull($device->refresh()->disabled_at);
        $this->assertSame('unregistered', $device->disabled_reason);
        $this->assertSame('invalid_token', PushDelivery::query()->first()->status);
    }

    public function test_a_server_error_stays_queued_for_retry(): void
    {
        $user = $this->user('Tim Doel', 'firebase-tim');
        $device = $this->device($user, 'token-tim');
        $campaign = NotificationCampaign::query()->create([
            'channel' => 'push',
            'name' => 'Retry',
            'heading' => 'Hi',
            'body' => 'Body',
            'audience' => 'test',
            'status' => 'queued',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
        ]);

        try {
            (new SendFcmChunk($campaign->id, [$device->id], 'Hi', 'Body'))->handle(app(FcmClient::class));
            $this->fail('Expected FCM to ask for a retry.');
        } catch (FcmRequestException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $this->assertSame('queued', PushDelivery::query()->first()->status);
        $this->assertNull($device->refresh()->disabled_at);
    }

    public function test_points_deposit_uses_fcm_and_keeps_the_balance_on_the_user(): void
    {
        $user = $this->user('Alex Builder', 'fb_alex');
        $this->device($user, 'token-alex');
        $this->fakeFcm();
        PointsCreditEvent::query()->create([
            'user_id' => 'fb_alex',
            'points_added' => 50,
            'balance_after' => 800,
            'reason' => 'subscriber_reward',
            'notify_pending' => true,
        ]);

        $stats = app(SubscriberPointsDispatcher::class)->dispatchPending();

        $this->assertSame(1, $stats['sent']);
        $this->assertSame('800', (string) $user->refresh()->tags['points']);
        $this->assertSame('50 Brick Points added', $this->fcmMessages()[0]['message']['notification']['title']);
        $this->assertSame('accepted', PushDelivery::query()->first()->status);
    }

    public function test_an_active_device_marks_push_ready(): void
    {
        $user = $this->user('Tim Doel', 'firebase-tim');
        $this->device($user, 'token-tim');

        $status = ChannelReadiness::forPeople([$user])->for($user);

        $this->assertTrue($status['push']);
        $this->assertSame('Push ready', $status['push_label']);
        $this->assertSame('Has an active FCM device.', $status['push_title']);
    }

    private function user(string $name, string $firebaseUid, ?string $onesignalId = null): AppUser
    {
        return AppUser::query()->create([
            'name' => $name,
            'user_id' => $firebaseUid,
            'onesignal_id' => $onesignalId,
            'platform' => 'ios',
            'tags' => ['points' => '750'],
        ]);
    }

    private function device(AppUser $user, string $token): PushDevice
    {
        return PushDevice::query()->create([
            'app_user_id' => $user->id,
            'revenuecat_id' => 'rc-'.$user->user_id,
            'firebase_uid' => $user->user_id,
            'platform' => 'ios',
            'token' => $token,
            'permission_status' => 'authorized',
            'last_seen_at' => now(),
        ]);
    }

    private function fakeFcm(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => function ($request) {
                return Http::response(['name' => 'projects/bricksearch/messages/'.$request->data()['message']['token']]);
            },
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fcmMessages(): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair) => $pair[0]->data())
            ->filter(fn ($body) => is_array($body) && isset($body['message']))
            ->values()
            ->all();
    }
}
