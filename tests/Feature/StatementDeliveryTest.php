<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Models\LocalAudience;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StatementDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-28 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_sending_statement_updates_last_statement_sent_at_on_audience_member(): void
    {
        Mail::fake();

        $segment = LocalAudience::query()->create([
            'name' => 'Test segment',
            'segment_keys' => [],
            'tag_filters' => [],
        ]);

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
                'original_purchase_date' => '2026-10-01',
            ],
        ]);

        $member = $segment->members()->create([
            'firebase_uid' => 'fb_alex',
            'onesignal_player_id' => 'os_alex',
            'display_name' => 'Alex Builder',
            'tags' => [],
        ]);

        $this->assertNull($member->fresh()->last_statement_sent_at);

        $this->actingAs(User::factory()->create())
            ->post(route('email.store'), [
                'subject' => 'Your credits statement',
                'body' => 'Period: {{ statement_period }}',
                'target_mode' => 'individual',
                'individual_user_id' => $recipient->id,
                'confirmed' => '1',
            ])
            ->assertRedirect();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo('alex@example.com')
                && str_contains($mail->htmlBody, '1 Oct 2026 – 27 Oct 2026');
        });

        $this->assertNotNull($member->fresh()->last_statement_sent_at);
        $this->assertSame(
            '2026-10-28 12:00:00',
            $member->fresh()->last_statement_sent_at?->format('Y-m-d H:i:s')
        );
    }
}
