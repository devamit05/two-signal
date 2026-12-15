<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessagePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_resolves_lookup_email_and_personalizes_name(): void
    {
        config([
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
            'onesignal.app_id' => 'app-test',
            'onesignal.rest_api_key' => 'key-test',
            'onesignal.users_api_url' => 'https://api.onesignal.com',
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
                    ['name' => 'bs_name', 'value' => 'Andrew Tuft'],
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
                        'brick_points' => '120',
                    ],
                ],
                'subscriptions' => [],
            ]),
            '*' => Http::response(['data' => ['points' => 120]], 200),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('message.preview'), [
                'channel' => 'email',
                'lookup' => 'andrewtuft9@gmail.com',
                'subject' => '{{ first_name }}, your statement',
                'body' => 'Hi {{ name }}',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Andrew Tuft')
            ->assertJsonPath('rendered.subject', 'Andrew, your statement')
            ->assertJsonPath('context_sample.name', 'Andrew Tuft');
    }
}
