<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OneSignalJourneyCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JourneyPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'onesignal.app_id' => 'app-1',
            'onesignal.rest_api_key' => 'test-key',
            'onesignal.users_api_url' => 'https://api.onesignal.com',
        ]);
        OneSignalJourneyCatalog::flushCache();
    }

    public function test_guest_cannot_view_journeys(): void
    {
        $this->get(route('journeys.index'))->assertRedirect(route('login'));
    }

    public function test_journeys_page_imports_onesignal_journeys_and_nests_local_programmes(): void
    {
        Http::fake([
            'api.onesignal.com/apps/*/journeys*' => Http::response([
                'journeys' => [
                    [
                        'id' => '0a1b2c3d-4e5f-6071-8293-a4b5c6d7e8f9',
                        'name' => 'Welcome series',
                        'state' => 'active',
                        'created_source' => 'dashboard',
                        'created_at' => '2026-06-01T14:00:00Z',
                        'updated_at' => '2026-06-02T09:30:00Z',
                        'started_at' => '2026-06-02T09:30:00Z',
                        'audience' => ['kind' => 'segment'],
                    ],
                ],
                'has_more' => false,
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('journeys.index'))
            ->assertOk()
            ->assertSee('OneSignal journeys')
            ->assertSee('Welcome series')
            ->assertSee('Segment')
            ->assertSee('Subscriber points')
            ->assertSee('Price-drop deals')
            ->assertSee(route('points-events.index'), false)
            ->assertSee(route('deals.index'), false)
            ->assertSee('Open in OneSignal');

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/apps/app-1/journeys');
        });
    }

    public function test_refresh_imports_journeys_from_onesignal(): void
    {
        Http::fake([
            'api.onesignal.com/apps/*/journeys*' => Http::response([
                'journeys' => [
                    [
                        'id' => 'journey-2',
                        'name' => 'Points reminder',
                        'state' => 'draft',
                        'audience' => ['kind' => 'event_trigger'],
                    ],
                ],
                'has_more' => false,
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->from(route('journeys.index'))
            ->post(route('journeys.refresh'))
            ->assertRedirect(route('journeys.index'))
            ->assertSessionHas('success', 'Imported 1 OneSignal journey.');

        $this->get(route('journeys.index'))
            ->assertSee('Points reminder')
            ->assertSee('Event trigger');
    }
}
