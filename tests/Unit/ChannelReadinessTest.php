<?php

namespace Tests\Unit;

use App\Models\OnesignalSubscription;
use App\Support\ChannelReadiness;
use PHPUnit\Framework\TestCase;

class ChannelReadinessTest extends TestCase
{
    public function test_email_and_push_are_ready_when_the_person_can_be_reached(): void
    {
        $status = ChannelReadiness::assess('player-1', [
            'bs_email' => 'ada@example.com',
        ], [
            $this->subscription([
                'invalid_identifier' => 0,
                'notification_types' => 1,
                'device_type' => 0,
            ]),
        ]);

        $this->assertTrue($status['email']);
        $this->assertTrue($status['push']);
        $this->assertSame('Email ready', $status['email_label']);
        $this->assertSame('Push ready', $status['push_label']);
    }

    public function test_invalid_push_token_and_email_opt_out_are_not_ready(): void
    {
        $status = ChannelReadiness::assess('player-tim', [
            'bs_email' => 'timdoel85@googlemail.com',
            'email_opt_out' => 'true',
        ], [
            $this->subscription([
                'onesignal_player_id' => 'player-tim',
                'invalid_identifier' => 1,
                'notification_types' => null,
                'device_type' => 0,
            ]),
        ]);

        $this->assertFalse($status['email']);
        $this->assertFalse($status['push']);
        $this->assertSame('Email opted out', $status['email_label']);
        $this->assertSame('Push opted out', $status['push_label']);
    }

    public function test_unsubscribed_email_subscription_blocks_email_without_a_tag(): void
    {
        $status = ChannelReadiness::assess('player-mail', [
            'email' => 'ada@example.com',
        ], [
            $this->subscription([
                'onesignal_player_id' => 'player-mail',
                'invalid_identifier' => 0,
                'notification_types' => -2,
                'device_type' => 11,
            ]),
        ]);

        $this->assertFalse($status['email']);
        $this->assertSame('Email opted out', $status['email_label']);
        $this->assertFalse($status['push']);
        $this->assertSame('No push', $status['push_label']);
    }

    public function test_missing_address_and_missing_subscription_are_not_ready(): void
    {
        $status = ChannelReadiness::assess('', ['name' => 'Pat'], []);

        $this->assertSame('No email', $status['email_label']);
        $this->assertSame('No push', $status['push_label']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscription(array $attributes): OnesignalSubscription
    {
        $subscription = new OnesignalSubscription;
        $subscription->setRawAttributes(array_merge([
            'onesignal_player_id' => 'player-1',
            'invalid_identifier' => null,
            'notification_types' => null,
            'device_type' => null,
        ], $attributes));

        return $subscription;
    }
}
