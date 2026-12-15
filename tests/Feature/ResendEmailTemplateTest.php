<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Models\AppUser;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ResendEmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_compose_email_includes_youtube_field(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('email.create'))
            ->assertOk()
            ->assertSee('YouTube video')
            ->assertSee('Add hyperlink')
            ->assertSee('Add deeplink')
            ->assertSee('Add image')
            ->assertSee('name="youtube_url"', false)
            ->assertDontSee('Pre-created in OneSignal');
    }

    public function test_compose_email_maps_onesignal_segment_names_to_local_filters(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('email.create', ['segment' => 'UK']))
            ->assertOk()
            ->assertSee('value="GB"', false)
            ->assertDontSee('Pre-created in OneSignal');
    }

    public function test_invalid_youtube_url_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('email.confirm'), [
                'subject' => 'Watch this',
                'body' => 'Hello',
                'youtube_url' => 'https://vimeo.com/123',
                'target_mode' => 'individual',
                'individual_lookup' => 'alex@example.com',
            ])
            ->assertSessionHasErrors('youtube_url');
    }

    public function test_saved_template_and_resend_mail_include_youtube_thumbnail(): void
    {
        Mail::fake();

        $recipient = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => ['bs_email' => 'alex@example.com'],
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('email.store'), [
                'subject' => 'Watch this',
                'body' => 'Hello from BrickSearch',
                'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9wgGcQ',
                'target_mode' => 'individual',
                'individual_user_id' => $recipient->id,
                'confirmed' => '1',
                'save_as_template' => '1',
                'template_name' => 'YouTube drop',
            ])
            ->assertRedirect();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo('alex@example.com')
                && str_contains($mail->htmlBody, 'dQw4w9wgGcQ')
                && str_contains($mail->htmlBody, 'img.youtube.com')
                && ! str_contains($mail->htmlBody, '<iframe');
        });

        $template = MessageTemplate::query()->where('name', 'YouTube drop')->first();
        $this->assertNotNull($template);
        $this->assertSame('email', $template->channel);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9wgGcQ', $template->youtube_url);
    }

    public function test_statement_preview_shows_a_demo_plan_without_a_local_subscriber(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('message.preview'), [
                'channel' => 'email',
                'subject' => 'Your credits statement',
                'body' => 'Here is this month’s balance.',
            ])
            ->assertOk()
            ->assertSee('Subscription:', false)
            ->assertSee('Monthly', false)
            ->assertSee('Auto-renewal:', false)
            ->assertSee('ON', false)
            ->assertDontSee('50 gifted per month', false)
            ->assertDontSee('Turn on auto-renew', false);
    }

    public function test_statement_preview_uses_credits_and_shows_the_plan_section(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => [
                'bs_email' => 'alex@example.com',
                'subscription_status' => 'active',
                'period_type' => 'annual',
                'original_purchase_date' => '2026-01-01',
                'expiration_date' => '2027-01-01',
                'will_renew' => 'true',
            ],
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('message.preview'), [
                'user_id' => $user->id,
                'channel' => 'email',
                'subject' => 'Your credits statement',
                'body' => 'Balance: {{ credits }}. User ID: {{ user_id }}',
            ])
            ->assertOk()
            ->assertJsonPath('context_sample.plan', 'Plan: Premium, Annual')
            ->assertSee('fb_alex', false)
            ->assertSee('alex@example.com', false)
            ->assertSee('Subscription:', false)
            ->assertSee('Annual', false)
            ->assertSee('Auto-renewal:', false)
            ->assertSee('ON', false)
            ->assertDontSee('50 gifted per month', false)
            ->assertSee('away from a', false)
            ->assertSee('LEGO Gift Voucher', false);
    }

    public function test_statement_preview_uses_revenuecat_country_currency(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => [
                'bs_email' => 'alex@example.com',
                'subscription_status' => 'active',
                'period_type' => 'monthly',
                'country' => 'US',
                'credits' => 1280,
            ],
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('message.preview'), [
                'user_id' => $user->id,
                'channel' => 'email',
                'subject' => 'Your credits statement',
                'body' => 'Balance: {{ credits }}',
            ])
            ->assertOk()
            ->assertSee('$20 LEGO Gift Voucher', false);
    }

    public function test_statement_email_includes_the_plan_section(): void
    {
        Mail::fake();

        $recipient = AppUser::query()->create([
            'name' => 'Alex Builder',
            'user_id' => 'fb_alex',
            'onesignal_id' => 'os_alex',
            'is_subscriber' => true,
            'tags' => [
                'bs_email' => 'alex@example.com',
                'subscription_status' => 'active',
                'period_type' => 'monthly',
                'will_renew' => 'true',
            ],
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('email.store'), [
                'subject' => 'Your credits statement',
                'body' => 'Here is this month’s balance.',
                'target_mode' => 'individual',
                'individual_user_id' => $recipient->id,
                'confirmed' => '1',
            ])
            ->assertRedirect();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo('alex@example.com')
                && str_contains($mail->htmlBody, 'Subscription:')
                && str_contains($mail->htmlBody, 'Monthly')
                && str_contains($mail->htmlBody, 'Auto-renewal:')
                && str_contains($mail->htmlBody, '>ON<')
                && str_contains($mail->htmlBody, 'alex@example.com')
                && (str_contains($mail->htmlBody, 'away from a') || str_contains($mail->htmlBody, 'able to redeem LEGO Gift'));
        });
    }

    public function test_individual_email_renders_profile_liquid_and_keeps_the_image(): void
    {
        Mail::fake();

        AppUser::query()->create([
            'name' => 'Andrew Tuft',
            'user_id' => 'fb_andrew',
            'onesignal_id' => 'os_andrew',
            'tags' => [
                'bs_email' => 'andrewtuft9@gmail.com',
                'bs_first_name' => 'Andrew',
            ],
        ]);

        $body = '<div>Hello {{ first_name }}, this note is for {{ email }}.</div>'
            .'<img src="https://example.com/set.png" alt="Set">';

        $this->actingAs(User::factory()->create())
            ->post(route('email.confirm'), [
                'subject' => 'Hi {{ first_name }}',
                'body' => $body,
                'target_mode' => 'individual',
                'individual_lookup' => 'andrewtuft9@gmail.com',
            ])
            ->assertOk()
            ->assertSee('Hi Andrew', false)
            ->assertSee('Hello Andrew, this note is for andrewtuft9@gmail.com.', false)
            ->assertSee('https://example.com/set.png', false);

        $this->post(route('email.store'), [
            'subject' => 'Hi {{ first_name }}',
            'body' => $body,
            'target_mode' => 'individual',
            'individual_lookup' => 'andrewtuft9@gmail.com',
            'confirmed' => '1',
        ])->assertRedirect();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo('andrewtuft9@gmail.com')
                && $mail->emailSubject === 'Hi Andrew'
                && str_contains($mail->htmlBody, 'Hello Andrew, this note is for andrewtuft9@gmail.com.')
                && str_contains($mail->htmlBody, 'https://example.com/set.png')
                && ! str_contains($mail->emailSubject.' '.$mail->htmlBody, '{{ first_name }}')
                && ! str_contains($mail->emailSubject.' '.$mail->htmlBody, '{{ user.first_name }}')
                && ! str_contains($mail->htmlBody, '{{ email }}');
        });
    }
}
