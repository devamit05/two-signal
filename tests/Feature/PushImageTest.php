<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\User;
use App\Services\OneSignalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PushImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_compose_push_includes_an_image_field(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('push.create'))
            ->assertOk()
            ->assertSee('Image (optional)')
            ->assertSee('name="image_url"', false);
    }

    public function test_push_image_must_be_https(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('push.confirm'), [
                'heading' => 'Hello',
                'body' => 'World',
                'image_url' => 'http://example.com/set.jpg',
                'target_mode' => 'segments',
                'segment_keys' => ['all'],
            ])
            ->assertSessionHasErrors('image_url');
    }

    public function test_confirm_shows_the_push_image(): void
    {
        AppUser::query()->create([
            'name' => 'Alex',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('push.confirm'), [
                'heading' => 'New set drop',
                'body' => 'A castle just landed.',
                'image_url' => 'https://cdn.example.com/castle.jpg',
                'target_mode' => 'segments',
                'segment_keys' => ['all'],
            ])
            ->assertOk()
            ->assertSee('https://cdn.example.com/castle.jpg')
            ->assertSee('src="https://cdn.example.com/castle.jpg"', false);
    }

    public function test_onesignal_payload_includes_rich_image_fields(): void
    {
        $payload = app(OneSignalService::class)->buildAudiencePush(
            heading: 'New set drop',
            content: 'A castle just landed.',
            segments: [['key' => 'all', 'label' => 'All', 'group' => 'Reach']],
            imageUrl: 'https://cdn.example.com/castle.jpg',
        );

        $this->assertSame('https://cdn.example.com/castle.jpg', $payload['big_picture']);
        $this->assertSame('https://cdn.example.com/castle.jpg', $payload['ios_attachments']['id']);
        $this->assertSame('https://cdn.example.com/castle.jpg', $payload['chrome_web_image']);
    }

    public function test_composer_open_prefills_the_push_image(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'push',
                'heading' => 'New set drop',
                'body' => 'A castle just landed.',
                'image_url' => 'https://cdn.example.com/castle.jpg',
                'segment_keys' => ['subscribers'],
            ])
            ->assertRedirect(route('push.create'))
            ->assertSessionHasInput('image_url', 'https://cdn.example.com/castle.jpg');
    }
}
