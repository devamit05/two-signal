<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\LocalAudience;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\ComposerAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComposerAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_shows_the_composer_search_bar(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('What should we send?')
            ->assertSee('a Resend email, or an audience from the local database');
    }

    public function test_guest_cannot_use_the_composer(): void
    {
        $this->postJson(route('assistant.store'), [
            'message' => 'Write a push to subscribers',
        ])->assertRedirect(route('login'));
    }

    public function test_missing_api_key_returns_unavailable(): void
    {
        config(['services.anthropic.key' => null]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('assistant.store'), [
                'message' => 'Write a push to subscribers',
            ])
            ->assertStatus(503)
            ->assertJsonFragment(['error' => 'Claude is not configured. Add ANTHROPIC_API_KEY to .env.']);
    }

    public function test_draft_request_returns_a_push_ready_to_open_in_compose(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response($this->claudeToolResponse([
                'mode' => 'draft',
                'channel' => 'push',
                'reply' => 'Drafted a subscriber points push.',
                'draft' => [
                    'heading' => '50 Brick Points added',
                    'body' => 'Thanks for being a Brick Search subscriber.',
                    'segment_keys' => ['subscribers'],
                ],
            ])),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('assistant.store'), [
                'message' => 'Push subscribers that 50 Brick Points just landed',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'draft')
            ->assertJsonPath('channel', 'push')
            ->assertJsonPath('draft.heading', '50 Brick Points added')
            ->assertJsonPath('draft.segment_keys.0', 'subscribers')
            ->assertJsonPath('audience_label', 'Subscription: Subscribers');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('x-api-key', 'test-key')
                && $request['tools'][0]['name'] === 'composer_reply'
                && ($request['thinking']['type'] ?? null) === 'disabled';
        });
    }

    public function test_how_to_question_returns_a_walkthrough(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response($this->claudeToolResponse([
                'mode' => 'guide',
                'reply' => 'Use Compose push, then pick the iOS chip.',
                'steps' => [
                    'Open Compose push.',
                    'Choose the iOS segment (and clear All).',
                    'Write the title and body, then Review & publish.',
                ],
            ])),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('assistant.store'), [
                'message' => 'How do I send a push to iOS only?',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'guide')
            ->assertJsonPath('draft', null)
            ->assertJsonPath('steps.1', 'Choose the iOS segment (and clear All).');
    }

    public function test_open_loads_a_push_draft_into_compose(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'push',
                'heading' => '50 Brick Points added',
                'body' => 'Thanks for being a subscriber.',
                'segment_keys' => ['subscribers'],
            ])
            ->assertRedirect(route('push.create'))
            ->assertSessionHasInput('heading', '50 Brick Points added')
            ->assertSessionHasInput('segment_keys', ['subscribers']);
    }

    public function test_open_loads_an_email_draft_into_compose(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'email',
                'subject' => 'Your Brick Points statement',
                'body' => 'Here is this month’s balance.',
                'segment_keys' => ['subscribers'],
            ])
            ->assertRedirect(route('email.create'))
            ->assertSessionHasInput('subject', 'Your Brick Points statement');
    }

    public function test_opening_an_email_maps_onesignal_keys_to_local_filters(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'email',
                'subject' => 'Welcome',
                'body' => 'Thanks for installing.',
                'segment_keys' => ['onesignal:iOS', 'onesignal:UK'],
            ])
            ->assertRedirect(route('email.create'))
            ->assertSessionHasInput('segment_keys', ['platform_ios'])
            ->assertSessionHasInput('tag_filters', [['key' => 'country', 'value' => 'GB']]);
    }

    public function test_segment_request_returns_a_draft_to_open_on_segments(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response($this->claudeToolResponse([
                'mode' => 'segment',
                'reply' => 'Drafted a UK subscribers segment.',
                'segment' => [
                    'name' => 'UK Subscribers',
                    'description' => 'Paying customers in the UK',
                    'filters' => [
                        ['parameter' => 'os:country', 'relation' => '=', 'value' => 'UK'],
                        ['parameter' => 'subscribers', 'relation' => '=', 'value' => 'paid', 'operator' => 'AND'],
                    ],
                ],
            ])),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('assistant.store'), [
                'message' => 'Create a segment of UK subscribers',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'segment')
            ->assertJsonPath('segment.source', 'local')
            ->assertJsonPath('segment.email_ok', true)
            ->assertJsonPath('segment.segment_keys.0', 'subscribers')
            ->assertJsonPath('segment.tag_filters.0.key', 'country')
            ->assertJsonPath('segment.tag_filters.0.value', 'GB');
    }

    public function test_open_saves_a_local_audience_and_opens_email_compose(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.segment'), [
                'source' => 'local',
                'channel' => 'email',
                'name' => 'UK Subscribers',
                'description' => 'Paying customers in the UK',
                'segment_keys' => ['subscribers'],
                'tag_filters' => [
                    ['key' => 'country', 'value' => 'GB'],
                ],
            ])
            ->assertRedirect();

        $audience = LocalAudience::query()->first();
        $this->assertNotNull($audience);
        $this->assertSame('UK Subscribers', $audience->name);
        $this->assertSame(['subscribers'], $audience->keys());
        $this->assertSame([['key' => 'country', 'value' => 'GB']], $audience->tags());
        $this->assertNull($audience->memberIds());
    }

    public function test_named_audience_is_matched_from_onesignal_into_local_users(): void
    {
        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'rest-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        foreach ([
            ['name' => 'Tim', 'user_id' => 'firebase-tim'],
            ['name' => 'Tim Two', 'user_id' => 'firebase-tim2'],
            ['name' => 'Tim Doel', 'user_id' => 'firebase-doel'],
            ['name' => 'Amy', 'user_id' => 'firebase-amy'],
            ['name' => 'Timothy', 'user_id' => 'firebase-timothy'],
        ] as $user) {
            AppUser::query()->create($user);
        }

        $csv = implode("\n", [
            'id,external_user_id,tags',
            'player-1,firebase-tim,"{""bs_first_name"":""Tim""}"',
            'player-2,firebase-amy,"{""bs_first_name"":""Amy""}"',
            'player-3,firebase-tim2,"{""bs_first_name"":""Tim""}"',
            'player-4,firebase-doel,"{""bs_name"":""Tim Doel""}"',
            'player-5,firebase-timothy,"{""bs_first_name"":""Timothy""}"',
            'player-9,missing,"{""bs_first_name"":""Tim""}"',
        ]);

        Http::fake([
            'onesignal.com/*' => Http::response(['csv_file_url' => 'https://exports.example/tim.csv']),
            'exports.example/*' => Http::response($csv),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('assistant.segment'), [
                'source' => 'local',
                'save_only' => '1',
                'name' => 'Named Tim',
                'segment_keys' => ['all'],
                'tag_filters' => [
                    ['key' => 'name', 'value' => 'Tim'],
                ],
            ])
            ->assertRedirect(route('segments.index'))
            ->assertSessionHas('success', function (string $message) {
                return str_contains($message, 'not created in OneSignal')
                    && str_contains($message, 'Opening it refreshes');
            });

        Http::assertNothingSent();

        $audience = LocalAudience::query()->first();
        $this->assertNotNull($audience);
        $this->assertFalse($audience->isFrozen());
        $this->assertSame(0, $audience->matchCount());

        $audience->refreshFromOneSignal();
        $this->assertTrue($audience->fresh()->isFrozen());

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id]))
            ->assertOk()
            ->assertSee('firebase-tim2')
            ->assertSee('firebase-doel')
            ->assertDontSee('firebase-amy')
            ->assertDontSee('firebase-timothy');

        Http::assertSentCount(2);

        $audience->refresh();
        $this->assertTrue($audience->isFrozen());
        $this->assertSame(4, $audience->members()->count());
        $this->assertSame(5, AppUser::query()->count());

        $this->actingAs(User::factory()->create())
            ->get(route('segments.members', ['audience' => $audience->id, 'q' => 'firebase-tim2']))
            ->assertOk()
            ->assertSee('firebase-tim2')
            ->assertDontSee('firebase-doel');

        Http::assertSentCount(2);
    }

    public function test_onesignal_segment_still_opens_the_onesignal_form(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.segment'), [
                'source' => 'onesignal',
                'name' => 'Inactive iOS',
                'description' => 'Have not opened in a week',
                'filters' => [
                    ['parameter' => 'os:last_session', 'relation' => '>', 'value' => '168', 'operator' => 'AND'],
                    ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'ios', 'operator' => 'AND'],
                ],
            ])
            ->assertRedirect(route('segments.index'))
            ->assertSessionHasInput('name', 'Inactive iOS')
            ->assertSessionHasInput('filters.0.parameter', 'os:last_session');
    }

    public function test_segment_filter_aliases_resolve(): void
    {
        $assistant = app(ComposerAssistant::class);

        $ios = $assistant->resolveFilterRow(['parameter' => 'iOS']);
        $this->assertSame('db:field:platform', $ios['parameter']);
        $this->assertSame('ios', $ios['value']);

        $uk = $assistant->resolveFilterRow(['parameter' => 'country', 'value' => 'United Kingdom']);
        $this->assertSame('os:country', $uk['parameter']);
        $this->assertSame('GB', $uk['value']);
    }

    public function test_segment_aliases_resolve_to_catalog_keys(): void
    {
        $assistant = app(ComposerAssistant::class);

        $this->assertSame(['subscribers'], $assistant->resolveSegmentKeys(['paid users'], 'push'));
        $this->assertSame(['platform_ios'], $assistant->resolveSegmentKeys(['iOS'], 'push'));
        $this->assertSame(['all'], $assistant->resolveSegmentKeys(['unknown-audience'], 'email'));
    }

    public function test_join_window_is_inferred_even_when_claude_only_returns_ios(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response($this->claudeToolResponse([
                'mode' => 'draft',
                'channel' => 'push',
                'reply' => 'Drafted a welcome push for iOS.',
                'draft' => [
                    'heading' => 'Welcome to Brick Search',
                    'body' => 'Thanks for installing — here is a set worth a look.',
                    'segment_keys' => ['platform_ios'],
                ],
            ])),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('assistant.store'), [
                'message' => 'create a push for ios users who joined in the last 36 hours',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'draft')
            ->assertJsonPath('draft.needs_onesignal_segments', false)
            ->assertJsonPath('draft.filters.0.parameter', 'db:field:platform')
            ->assertJsonPath('draft.filters.0.value', 'ios')
            ->assertJsonPath('draft.filters.1.parameter', 'os:first_session')
            ->assertJsonPath('draft.filters.1.relation', '<')
            ->assertJsonPath('draft.filters.1.value', '36')
            ->assertJsonPath('draft.segment_keys.0', 'platform_ios')
            ->assertJsonPath('draft.segment_keys.1', 'first_seen:<36');
    }

    public function test_opening_a_timed_push_uses_local_first_seen_instead_of_onesignal_segments(): void
    {
        config([
            'onesignal.app_id' => 'test-app',
            'onesignal.rest_api_key' => 'test-key',
            'onesignal.api_url' => 'https://onesignal.com/api/v1',
        ]);

        Http::fake();

        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'push',
                'heading' => 'Welcome to Brick Search',
                'body' => 'Thanks for installing.',
                'filters' => [
                    ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'ios'],
                    ['parameter' => 'os:first_session', 'relation' => '<', 'value' => '36', 'operator' => 'AND'],
                ],
            ])
            ->assertRedirect(route('push.create'))
            ->assertSessionHasInput('heading', 'Welcome to Brick Search')
            ->assertSessionHasInput('segment_keys', ['platform_ios', 'first_seen:<36']);

        Http::assertNothingSent();
    }

    public function test_opening_a_timed_push_without_onesignal_still_opens_compose(): void
    {
        config([
            'onesignal.app_id' => null,
            'onesignal.rest_api_key' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('assistant.open'), [
                'channel' => 'push',
                'heading' => 'Welcome to Brick Search',
                'body' => 'Thanks for installing.',
                'filters' => [
                    ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'ios'],
                    ['parameter' => 'os:first_session', 'relation' => '<', 'value' => '36', 'operator' => 'AND'],
                ],
            ])
            ->assertRedirect(route('push.create'))
            ->assertSessionHasInput('segment_keys', ['platform_ios', 'first_seen:<36']);
    }

    public function test_open_saves_a_timed_local_audience(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('assistant.segment'), [
                'source' => 'local',
                'channel' => 'push',
                'name' => 'New iOS',
                'filters' => [
                    ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'ios'],
                    ['parameter' => 'os:first_session', 'relation' => '<', 'value' => '36', 'operator' => 'AND'],
                ],
            ])
            ->assertRedirect();

        $audience = LocalAudience::query()->first();
        $this->assertNotNull($audience);
        $this->assertSame('New iOS', $audience->name);
        $this->assertSame(['platform_ios', 'first_seen:<36'], $audience->keys());
    }

    public function test_infer_join_window_from_natural_language(): void
    {
        $assistant = app(ComposerAssistant::class);
        $filters = $assistant->inferAudienceFiltersFromMessage(
            'create a push for ios users who joined in the last 36 hours'
        );

        $this->assertSame('db:field:platform', $filters[0]['parameter']);
        $this->assertSame('ios', $filters[0]['value']);
        $this->assertSame('os:first_session', $filters[1]['parameter']);
        $this->assertSame('<', $filters[1]['relation']);
        $this->assertSame('36', $filters[1]['value']);
    }

    public function test_stream_request_keeps_the_connection_open_until_claude_replies(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        $this->mock(ComposerAssistant::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('streamChat')
                ->once()
                ->andReturnUsing(function (string $message, array $history, ?callable $whileWaiting = null) {
                    if ($whileWaiting) {
                        $whileWaiting();
                    }

                    return [
                        'mode' => 'guide',
                        'channel' => null,
                        'reply' => 'Still here.',
                        'steps' => [],
                        'draft' => null,
                        'segment' => null,
                        'audience_label' => null,
                    ];
                });
        });

        $response = $this->actingAs(User::factory()->create())
            ->withHeaders(['X-Composer-Stream' => '1'])
            ->postJson(route('assistant.store'), [
                'message' => 'How do I send a push?',
            ]);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');
        $response->assertHeader('X-Accel-Buffering', 'no');
        $body = $response->streamedContent();
        $this->assertStringContainsString('event: ping', $body);
        $this->assertStringContainsString('event: result', $body);
        $this->assertStringContainsString('Still here.', $body);
    }

    public function test_stream_parser_assembles_split_tool_json(): void
    {
        $assistant = app(ComposerAssistant::class);
        $state = $assistant->newStreamState();
        $event = 'data: '.json_encode([
            'type' => 'content_block_delta',
            'delta' => [
                'type' => 'input_json_delta',
                'partial_json' => '{"mode":"guide","reply":"Use Compose push."}',
            ],
        ])."\n\n";
        $cut = intdiv(strlen($event), 2);

        $assistant->ingestStreamChunk(substr($event, 0, $cut), $state);
        $assistant->ingestStreamChunk(substr($event, $cut), $state);

        $result = $assistant->finishStream($state, 'How do I send a push?');

        $this->assertSame('guide', $result['mode']);
        $this->assertSame('Use Compose push.', $result['reply']);
    }

    public function test_stream_parser_surfaces_claude_errors(): void
    {
        $assistant = app(ComposerAssistant::class);
        $state = $assistant->newStreamState();
        $assistant->ingestStreamChunk("data: {\"type\":\"error\",\"error\":{\"message\":\"Overloaded\"}}\n\n", $state);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Overloaded');
        $assistant->finishStream($state, 'Write a push');
    }

    public function test_statement_drafts_default_to_the_first_name_subject(): void
    {
        $draft = app(ComposerAssistant::class)->normalizeDraft([
            'body' => 'Here is this month’s credits statement.',
        ], 'email', 'Email a credits statement');

        $this->assertSame(
            '{{ first_name }}, your Brick Search credits statement is ready',
            $draft['subject']
        );
    }

    public function test_points_template_request_loads_saved_template_and_individual(): void
    {
        MessageTemplate::query()->create([
            'name' => 'Points statement',
            'channel' => 'email',
            'subject' => '{{ first_name }}, your Brick Search credits statement is ready',
            'body' => '<table><tr><td><img src="{}" alt="Brick Search"></td></tr></table>',
            'image_url' => 'https://bricksearch.app/assets/BS%20LOGO%20BLUE-STACK.png',
        ]);

        $draft = app(ComposerAssistant::class)->normalizeDraft([], 'email', 'Send an email to Andrew Tuft using the points template');

        $this->assertSame('individual', $draft['target_mode']);
        $this->assertSame('Andrew Tuft', $draft['individual_lookup']);
        $this->assertStringContainsString('Points statement', $draft['name']);
        $this->assertStringContainsString('BS%20LOGO%20BLUE-STACK.png', $draft['body']);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function claudeToolResponse(array $input): array
    {
        return [
            'content' => [
                [
                    'type' => 'thinking',
                    'thinking' => 'Choosing a draft.',
                ],
                [
                    'type' => 'tool_use',
                    'name' => 'composer_reply',
                    'input' => $input,
                ],
            ],
        ];
    }
}
