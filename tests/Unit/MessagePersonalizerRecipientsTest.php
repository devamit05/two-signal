<?php

namespace Tests\Unit;

use App\Models\AppUser;
use App\Support\MessagePersonalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessagePersonalizerRecipientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_recipients_use_app_user_id_without_onesignal_player_id(): void
    {
        $user = AppUser::query()->create([
            'name' => 'Sam',
            'user_id' => 'firebase-sam',
            'onesignal_id' => '',
            'tags' => ['bs_email' => 'sam@example.com'],
        ]);

        $recipients = MessagePersonalizer::recipients([
            'target_mode' => 'individual',
            'onesignal_ids' => [],
            'external_ids' => ['firebase-sam'],
            'emails' => ['sam@example.com'],
            'app_user_ids' => [$user->id],
            'segment_keys' => ['individual'],
            'tag_filters' => [],
            'is_broadcast' => false,
        ]);

        $this->assertCount(1, $recipients);
        $this->assertSame($user->id, $recipients->first()->id);
    }
}
