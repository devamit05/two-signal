<?php

namespace Tests\Feature;

use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PushTemplateComposeTest extends TestCase
{
    use RefreshDatabase;

    public function test_compose_from_push_template_prefills_hidden_message_fields(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => 'Points push',
            'channel' => 'push',
            'heading' => '50 points added',
            'body' => 'Thanks for subscribing.',
            'url' => 'https://example.com/deep',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('push.create', ['template' => $template->id]))
            ->assertOk()
            ->assertSee('Points push', false)
            ->assertSee('Thanks for subscribing.', false)
            ->assertSee('<input type="hidden" id="body" name="body" value="Thanks for subscribing."', false);
    }

    public function test_push_template_with_empty_body_opens_message_fields(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => 'Title only',
            'channel' => 'push',
            'heading' => 'Hello',
            'body' => '',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('push.create', ['template' => $template->id]))
            ->assertOk()
            ->assertSee('id="body-editor"', false)
            ->assertDontSee('<input type="hidden" id="body" name="body"', false);
    }

    public function test_push_template_use_link_from_index_opens_compose(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => 'Launch',
            'channel' => 'push',
            'heading' => 'Hi',
            'body' => 'Body copy',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('templates.index'))
            ->assertOk()
            ->assertSee(route('push.create', ['template' => $template->id]), false);
    }
}
