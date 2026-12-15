<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTestSendTest extends TestCase
{
    use RefreshDatabase;

    public function test_compose_page_offers_a_test_send(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'me@example.com']))
            ->get(route('email.create'))
            ->assertOk()
            ->assertSee('Send this preview as a test email')
            ->assertSee('value="me@example.com"', false);
    }

    public function test_test_email_is_sent_to_one_address_personalised_and_tagged(): void
    {
        Mail::fake();

        $user = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'tags' => ['bs_email' => 'alex@example.com'],
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('email.test'), [
                'to' => 'me@example.com',
                'subject' => 'Hi {{ name }}',
                'body' => 'Hello {{ name }}, welcome.',
                'preview_user_id' => $user->id,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Test email sent to me@example.com as '.$user->displayName().'.');

        Mail::assertSent(CampaignMail::class, 1);
        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo('me@example.com')
                && ! $mail->hasTo('alex@example.com')
                && str_starts_with($mail->emailSubject, '[Test] ')
                && str_contains($mail->emailSubject, 'Alex')
                && str_contains($mail->htmlBody, 'Hello Alex');
        });

        $this->assertSame(0, NotificationCampaign::query()->count());
    }

    public function test_test_email_works_without_a_preview_user(): void
    {
        Mail::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('email.test'), [
                'to' => 'me@example.com',
                'subject' => 'Plain',
                'body' => 'No personalisation here.',
            ])
            ->assertOk();

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail) => $mail->emailSubject === '[Test] Plain');
    }

    public function test_test_email_requires_a_valid_address_subject_and_body(): void
    {
        Mail::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('email.test'), ['to' => 'nope', 'subject' => '', 'body' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to', 'subject', 'body']);

        Mail::assertNothingSent();
    }

    public function test_invalid_youtube_link_is_rejected(): void
    {
        Mail::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('email.test'), [
                'to' => 'me@example.com',
                'subject' => 'Hi',
                'body' => 'Hello',
                'youtube_url' => 'https://vimeo.com/123',
            ])
            ->assertUnprocessable();

        Mail::assertNothingSent();
    }

    public function test_guests_cannot_send_test_emails(): void
    {
        Mail::fake();

        $this->postJson(route('email.test'), [
            'to' => 'me@example.com',
            'subject' => 'Hi',
            'body' => 'Hello',
        ])->assertRedirect(route('login'));

        Mail::assertNothingSent();
    }
}
