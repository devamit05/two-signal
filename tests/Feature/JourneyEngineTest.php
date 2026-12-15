<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Models\AppUser;
use App\Models\Journey;
use App\Models\JourneyEnrollment;
use App\Models\User;
use App\Services\JourneyEnroller;
use App\Services\JourneyRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class JourneyEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Mail::fake();
    }

    public function test_billing_issue_enrolls_once_and_sends_one_email(): void
    {
        $user = $this->person();
        $enroller = app(JourneyEnroller::class);

        $enroller->enrollMatching($user, 'BILLING_ISSUE');
        $enroller->enrollMatching($user, 'BILLING_ISSUE');

        $this->assertSame(1, JourneyEnrollment::query()->count());

        $runner = app(JourneyRunner::class);
        $runner->runDue();
        $runner->runDue();

        Mail::assertSent(CampaignMail::class, 1);
        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->emailSubject === 'Please update your payment method'
                && str_contains($mail->htmlBody, 'Ada');
        });

        $enrollment = JourneyEnrollment::query()->first();
        $this->assertSame('completed', $enrollment->state);
        $this->assertSame('end', $enrollment->exit_reason);
    }

    public function test_wait_holds_the_email_until_it_is_due(): void
    {
        Journey::query()->create([
            'key' => 'wait_then_email',
            'name' => 'Wait then email',
            'state' => 'active',
            'trigger' => ['type' => 'subscription_event', 'event' => 'TEST_WAIT'],
            'steps' => [
                ['type' => 'wait', 'seconds' => 300],
                ['type' => 'send_email', 'subject' => 'Later', 'body' => 'Hello {{ name }}'],
                ['type' => 'end'],
            ],
        ]);

        $user = $this->person();
        app(JourneyEnroller::class)->enrollMatching($user, 'TEST_WAIT');

        app(JourneyRunner::class)->runDue();
        Mail::assertNothingSent();

        $enrollment = JourneyEnrollment::query()->whereHas('journey', fn ($query) => $query->where('key', 'wait_then_email'))->first();
        $this->assertSame(1, $enrollment->current_step);
        $this->assertTrue($enrollment->next_run_at->isFuture());

        $this->travel(6)->minutes();
        app(JourneyRunner::class)->runDue();

        Mail::assertSent(CampaignMail::class, 1);
        $this->assertSame('completed', $enrollment->fresh()->state);
    }

    public function test_missing_email_exits_without_sending(): void
    {
        $user = AppUser::query()->create([
            'user_id' => 'uid-no-email',
            'revenuecat_id' => 'rc-no-email',
            'name' => 'No Email',
        ]);

        app(JourneyEnroller::class)->enrollMatching($user, 'BILLING_ISSUE');
        app(JourneyRunner::class)->runDue();

        Mail::assertNothingSent();
        $this->assertSame('exited', JourneyEnrollment::query()->first()->state);
        $this->assertSame('no_email', JourneyEnrollment::query()->first()->exit_reason);
    }

    public function test_journeys_page_lists_the_desk_journey(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('journeys.index'))
            ->assertOk()
            ->assertSee('Desk journeys')
            ->assertSee('Billing error')
            ->assertSee('BILLING_ISSUE');
    }

    private function person(): AppUser
    {
        return AppUser::query()->create([
            'user_id' => 'uid-ada',
            'revenuecat_id' => 'rc-ada',
            'name' => 'Ada',
            'tags' => ['bs_email' => 'ada@example.com'],
        ]);
    }
}
