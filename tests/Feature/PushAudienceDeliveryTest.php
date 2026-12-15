<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushAudienceDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'onesignal.app_id' => '',
            'onesignal.rest_api_key' => '',
            'onesignal.bricksearch.api_key' => '',
            'revenuecat.enabled' => false,
            'revenuecat.api_key' => '',
            'revenuecat.project_id' => '',
        ]);
        Http::preventStrayRequests();
    }

    public function test_push_compose_can_preview_and_send_an_email_or_a_segment(): void
    {
        $ios = AppUser::query()->create([
            'name' => 'Tim Doel',
            'user_id' => 'firebase-tim',
            'onesignal_id' => 'player-tim',
            'platform' => 'ios',
            'tags' => ['bs_email' => 'tim@example.com'],
        ]);
        AppUser::query()->create([
            'name' => 'Ada Android',
            'user_id' => 'firebase-ada',
            'onesignal_id' => 'player-ada',
            'platform' => 'android',
            'tags' => ['bs_email' => 'ada@example.com'],
        ]);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('push.create'))
            ->assertOk()
            ->assertSee('Segments / tags')
            ->assertSee('Single ID or email')
            ->assertSee('id="message-preview-panel"', false);

        $this->actingAs($admin)
            ->postJson(route('audience.preview'), [
                'target_mode' => 'individual',
                'individual_lookup' => 'tim@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('target_mode', 'individual');

        $this->actingAs($admin)
            ->postJson(route('message.preview'), [
                'channel' => 'push',
                'target_mode' => 'individual',
                'individual_lookup' => 'tim@example.com',
                'lookup' => 'tim@example.com',
                'heading' => 'Hi {{ first_name }}',
                'body' => 'Hello {{ name }}',
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $ios->id)
            ->assertJsonPath('user.email', 'tim@example.com')
            ->assertJsonPath('rendered.heading', 'Hi Tim')
            ->assertJsonPath('rendered.body', 'Hello Tim Doel');

        $this->actingAs($admin)
            ->postJson(route('audience.preview'), [
                'target_mode' => 'segments',
                'segment_keys' => ['platform_ios'],
            ])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('target_mode', 'segments');

        $this->actingAs($admin)
            ->postJson(route('message.preview'), [
                'channel' => 'push',
                'target_mode' => 'segments',
                'segment_keys' => ['platform_ios'],
                'user_id' => AppUser::query()->where('platform', 'android')->value('id'),
                'heading' => 'Hi {{ first_name }}',
                'body' => 'iOS only',
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $ios->id)
            ->assertJsonPath('rendered.heading', 'Hi Tim');

        $sent = [];
        config([
            'onesignal.app_id' => 'app-test',
            'onesignal.rest_api_key' => 'key-test',
            'onesignal.api_url' => 'https://onesignal.test/api/v1',
        ]);
        Http::fake(function ($request) use (&$sent) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/notifications')) {
                $sent[] = $request->data();

                return Http::response(['id' => 'notif-'.count($sent), 'recipients' => 1]);
            }

            $this->fail('Unexpected request '.$request->method().' '.$request->url());
        });

        $this->actingAs($admin)
            ->post(route('push.store'), [
                'heading' => 'Hi Tim',
                'body' => 'Just you',
                'target_mode' => 'individual',
                'individual_lookup' => 'tim@example.com',
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(['player-tim'], $sent[0]['include_player_ids']);
        $this->assertArrayNotHasKey('included_segments', $sent[0]);
        $this->assertSame('sent', NotificationCampaign::query()->latest('id')->value('status'));

        $this->actingAs($admin)
            ->post(route('push.store'), [
                'heading' => 'iOS drop',
                'body' => 'Segment',
                'target_mode' => 'segments',
                'segment_keys' => ['platform_ios'],
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(['player-tim'], $sent[1]['include_player_ids']);
        $this->assertNotContains('player-ada', $sent[1]['include_player_ids']);

        $this->actingAs($admin)
            ->post(route('push.store'), [
                'heading' => 'Everyone',
                'body' => 'All subscribed',
                'target_mode' => 'segments',
                'segment_keys' => ['all'],
                'confirmed' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(['Subscribed Users'], $sent[2]['included_segments']);
        $this->assertArrayNotHasKey('include_player_ids', $sent[2]);
        Http::assertSentCount(3);
    }
}
