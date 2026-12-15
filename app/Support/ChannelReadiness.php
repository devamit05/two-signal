<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Models\OnesignalSubscription;
use App\Models\PushDevice;
use Illuminate\Support\Facades\Schema;

class ChannelReadiness
{
    public const EMAIL_DEVICE = 11;

    public const SMS_DEVICE = 14;

    /**
     * @param  array<string, list<OnesignalSubscription>>  $byPlayer
     * @param  array<string, list<OnesignalSubscription>>  $byExternal
     */
    /**
     * @param  list<int>  $fcmReadyUserIds
     */
    public function __construct(
        private array $byPlayer = [],
        private array $byExternal = [],
        private array $fcmReadyUserIds = [],
    ) {}

    public static function forPeople(iterable $people): self
    {
        $playerIds = [];
        $externalIds = [];
        foreach ($people as $person) {
            [$playerId, $externalId] = self::identity($person);
            if ($playerId !== '') {
                $playerIds[] = $playerId;
            }
            if ($externalId !== '') {
                $externalIds[] = $externalId;
            }
        }

        $fcmReadyUserIds = self::fcmReadyUserIds($people);

        if (! Schema::hasTable('onesignal_subscriptions') || ($playerIds === [] && $externalIds === [])) {
            return new self([], [], $fcmReadyUserIds);
        }

        $rows = OnesignalSubscription::query()
            ->where(function ($query) use ($playerIds, $externalIds) {
                if ($playerIds !== []) {
                    $query->whereIn('onesignal_player_id', array_values(array_unique($playerIds)));
                }
                if ($externalIds !== []) {
                    $method = $playerIds === [] ? 'whereIn' : 'orWhereIn';
                    $query->{$method}('external_user_id', array_values(array_unique($externalIds)));
                }
            })
            ->get();

        $byPlayer = [];
        $byExternal = [];
        foreach ($rows as $row) {
            $byPlayer[$row->onesignal_player_id][] = $row;
            if (filled($row->external_user_id)) {
                $byExternal[$row->external_user_id][] = $row;
            }
        }

        return new self($byPlayer, $byExternal, $fcmReadyUserIds);
    }

    /**
     * @return list<int>
     */
    private static function fcmReadyUserIds(iterable $people): array
    {
        if (! Schema::hasTable('push_devices')) {
            return [];
        }

        $userIds = [];
        foreach ($people as $person) {
            if ($person instanceof AppUser) {
                $userIds[] = (int) $person->id;
            }
        }

        if ($userIds === []) {
            return [];
        }

        return PushDevice::query()
            ->active()
            ->whereIn('app_user_id', array_values(array_unique($userIds)))
            ->pluck('app_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return array{email: bool, push: bool, email_label: string, push_label: string, email_title: string, push_title: string}
     */
    public function for(object $person): array
    {
        [$playerId, $externalId, $tags] = self::identity($person);
        $status = self::assess($playerId, $tags, $this->subscriptions($playerId, $externalId));

        if (
            $person instanceof AppUser
            && in_array((int) $person->id, $this->fcmReadyUserIds, true)
            && ! self::pushOptedOut(self::normalizeTags($tags))
        ) {
            $status['push'] = true;
            $status['push_label'] = 'Push ready';
            $status['push_title'] = 'Has an active FCM device.';
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  list<OnesignalSubscription>  $subscriptions
     * @return array{email: bool, push: bool, email_label: string, push_label: string, email_title: string, push_title: string}
     */
    public static function assess(string $playerId, array $tags, array $subscriptions = []): array
    {
        $tags = self::normalizeTags($tags);
        $email = self::emailAddress($tags);
        $emailOptOut = self::emailOptedOut($tags);
        $pushOptOut = self::pushOptedOut($tags);

        $emailVotes = [];
        $pushVotes = [];
        foreach ($subscriptions as $subscription) {
            $emailVote = self::emailDeliverable($subscription);
            if ($emailVote !== null) {
                $emailVotes[] = $emailVote;
            }
            $pushVote = self::pushDeliverable($subscription);
            if ($pushVote !== null) {
                $pushVotes[] = $pushVote;
            }
        }

        if ($email === null) {
            $emailReady = false;
            $emailLabel = 'No email';
            $emailTitle = 'No email address on this person.';
        } elseif ($emailOptOut || ($emailVotes !== [] && ! in_array(true, $emailVotes, true))) {
            $emailReady = false;
            $emailLabel = 'Email opted out';
            $emailTitle = 'This person has opted out of email.';
        } else {
            $emailReady = true;
            $emailLabel = 'Email ready';
            $emailTitle = 'Has an email address and has not opted out.';
        }

        $hasPushSubscription = false;
        foreach ($subscriptions as $subscription) {
            $device = self::intAttribute($subscription, 'device_type');
            if ($device !== self::EMAIL_DEVICE && $device !== self::SMS_DEVICE) {
                $hasPushSubscription = true;
            }
        }

        if ($pushOptOut || ($pushVotes !== [] && ! in_array(true, $pushVotes, true))) {
            $pushReady = false;
            $pushLabel = 'Push opted out';
            $pushTitle = 'Opted out of push, notifications are not allowed, or the device token is invalid.';
        } elseif (in_array(true, $pushVotes, true) || $hasPushSubscription || ($subscriptions === [] && $playerId !== '')) {
            $pushReady = true;
            $pushLabel = 'Push ready';
            $pushTitle = $pushVotes === []
                ? 'Has a OneSignal subscription. Opt-out status is not on the local mirror yet.'
                : 'Has a subscribed push device.';
        } else {
            $pushReady = false;
            $pushLabel = 'No push';
            $pushTitle = 'No OneSignal subscription for push.';
        }

        return [
            'email' => $emailReady,
            'push' => $pushReady,
            'email_label' => $emailLabel,
            'push_label' => $pushLabel,
            'email_title' => $emailTitle,
            'push_title' => $pushTitle,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2?: array<string, mixed>}
     */
    private static function identity(object $person): array
    {
        if ($person instanceof AudienceMember) {
            return [
                trim((string) $person->onesignal_player_id),
                trim((string) $person->firebase_uid),
                is_array($person->tags) ? $person->tags : [],
            ];
        }

        if ($person instanceof AppUser) {
            return [
                trim((string) $person->onesignal_id),
                trim((string) $person->user_id),
                is_array($person->tags) ? $person->tags : [],
            ];
        }

        return ['', '', []];
    }

    /**
     * @return list<OnesignalSubscription>
     */
    private function subscriptions(string $playerId, string $externalId): array
    {
        $subs = [];
        $seen = [];
        foreach (array_merge($this->byPlayer[$playerId] ?? [], $this->byExternal[$externalId] ?? []) as $subscription) {
            $id = $subscription->onesignal_player_id;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $subs[] = $subscription;
        }

        return $subs;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @return array<string, string>
     */
    private static function normalizeTags(array $tags): array
    {
        $out = [];
        foreach ($tags as $key => $value) {
            if (! is_string($key) || $key === '' || is_array($value)) {
                continue;
            }
            $out[strtolower($key)] = trim((string) $value);
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $tags
     */
    private static function emailAddress(array $tags): ?string
    {
        foreach (['bs_email', 'email', 'email_address'] as $key) {
            $value = $tags[$key] ?? '';
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $tags
     */
    private static function emailOptedOut(array $tags): bool
    {
        foreach (['email_opt_out', 'email_unsubscribed', 'unsubscribed_email', 'opted_out_email'] as $key) {
            if (self::truthy($tags[$key] ?? null)) {
                return true;
            }
        }

        foreach (['marketing_emails', 'email_consent', 'email_notifications'] as $key) {
            if (! array_key_exists($key, $tags)) {
                continue;
            }
            if (self::falsy($tags[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $tags
     */
    private static function pushOptedOut(array $tags): bool
    {
        foreach (['push_opt_out', 'push_unsubscribed', 'unsubscribed_push', 'opted_out_push', 'notifications_opt_out'] as $key) {
            if (self::truthy($tags[$key] ?? null)) {
                return true;
            }
        }

        if (self::truthy($tags['invalid_identifier'] ?? null)) {
            return true;
        }

        if (isset($tags['notification_types']) && is_numeric($tags['notification_types']) && (int) $tags['notification_types'] <= 0) {
            return true;
        }

        return false;
    }

    private static function emailDeliverable(OnesignalSubscription $subscription): ?bool
    {
        if (self::intAttribute($subscription, 'device_type') !== self::EMAIL_DEVICE) {
            return null;
        }

        return self::subscriptionEnabled($subscription);
    }

    private static function pushDeliverable(OnesignalSubscription $subscription): ?bool
    {
        $device = self::intAttribute($subscription, 'device_type');
        if ($device === self::EMAIL_DEVICE || $device === self::SMS_DEVICE) {
            return null;
        }

        return self::subscriptionEnabled($subscription);
    }

    private static function subscriptionEnabled(OnesignalSubscription $subscription): ?bool
    {
        $invalid = self::boolAttribute($subscription, 'invalid_identifier');
        $types = self::intAttribute($subscription, 'notification_types');
        if ($invalid === null && $types === null) {
            return null;
        }
        if ($invalid === true) {
            return false;
        }
        if ($types !== null && $types <= 0) {
            return false;
        }

        return true;
    }

    private static function boolAttribute(OnesignalSubscription $subscription, string $key): ?bool
    {
        $attributes = $subscription->getAttributes();
        if (! array_key_exists($key, $attributes) || $attributes[$key] === null || $attributes[$key] === '') {
            return null;
        }

        $raw = strtolower(trim((string) $attributes[$key]));
        if (in_array($raw, ['1', 'true', 't', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($raw, ['0', 'false', 'f', 'no', 'n'], true)) {
            return false;
        }

        return null;
    }

    private static function intAttribute(OnesignalSubscription $subscription, string $key): ?int
    {
        $attributes = $subscription->getAttributes();
        if (! array_key_exists($key, $attributes) || $attributes[$key] === null || $attributes[$key] === '') {
            return null;
        }
        if (! is_numeric($attributes[$key])) {
            return null;
        }

        return (int) $attributes[$key];
    }

    private static function truthy(?string $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 't', 'yes', 'y', 'on', 'unsubscribed', 'opted_out', 'opted-out'], true);
    }

    private static function falsy(?string $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['0', 'false', 'f', 'no', 'n', 'off', 'unsubscribed', 'opted_out', 'opted-out'], true);
    }
}
