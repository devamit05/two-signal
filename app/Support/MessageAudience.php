<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\LocalAudience;
use App\Models\PushDevice;
use App\Services\OneSignalService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MessageAudience
{
    /**
     * @return array<string, mixed>
     */
    public static function pushRules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'heading' => ['required', 'string', 'max:2000'],
            'body' => ['required', 'string'],
            'url' => ['nullable', 'url', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048', self::httpsImageUrlRule()],
            'onesignal_template_id' => ['nullable', 'string', 'max:64'],
            'target_mode' => ['nullable', 'in:segments,individual'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string', self::segmentKeyRule()],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string', 'max:255'],
            'tag_filters.*.value' => ['nullable', 'string', 'max:255'],
            'individual_lookup' => ['nullable', 'string', 'max:255'],
            'individual_user_id' => ['nullable', 'integer', 'exists:app_users,id'],
            'local_audience_id' => ['nullable', 'integer', self::localAudienceIdRule()],
            'send_after' => ['nullable', 'date'],
            'save_as_template' => ['nullable', 'boolean'],
            'template_name' => ['nullable', 'string', 'max:255'],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function emailRules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:2000'],
            'body' => ['required', 'string'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'youtube_url' => ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && ! YouTubeVideo::parse((string) $value)) {
                    $fail('Enter a valid YouTube URL.');
                }
            }],
            'onesignal_template_id' => ['nullable', 'string', 'max:64'],
            'target_mode' => ['nullable', 'in:segments,individual'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string', self::segmentKeyRule()],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string', 'max:255'],
            'tag_filters.*.value' => ['nullable', 'string', 'max:255'],
            'individual_lookup' => ['nullable', 'string', 'max:255'],
            'individual_user_id' => ['nullable', 'integer', 'exists:app_users,id'],
            'local_audience_id' => ['nullable', 'integer', self::localAudienceIdRule()],
            'send_after' => ['nullable', 'date'],
            'save_as_template' => ['nullable', 'boolean'],
            'template_name' => ['nullable', 'string', 'max:255'],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return \Closure(string, mixed, \Closure): void
     */
    public static function localAudienceIdRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if ($value === null || $value === '') {
                return;
            }
            if (! LocalAudience::query()->whereKey($value)->exists()) {
                $fail('The selected audience is invalid.');
            }
        };
    }

    /**
     * @return \Closure(string, mixed, \Closure): void
     */
    protected static function httpsImageUrlRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }
            if (! filter_var($value, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($value), 'https://')) {
                $fail('The image must be a public https URL.');
            }
        };
    }

    /**
     * @return \Closure(string, mixed, \Closure): void
     */
    protected static function segmentKeyRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $value = (string) $value;
            if (SegmentCatalog::find($value)) {
                return;
            }
            if (OneSignalSegmentCatalog::isOneSignalKey($value) && OneSignalSegmentCatalog::find($value)) {
                return;
            }
            $fail('The selected segment is invalid.');
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *   target_mode: string,
     *   segment_keys: list<string>,
     *   tag_filters: list<array{key: string, value: string}>,
     *   segments: list<array{key: string, label: string, group: string}>,
     *   onesignal_ids: list<string>,
     *   external_ids: list<string>,
     *   emails: list<string>,
     *   included_segments: list<string>,
     *   audience_label: string,
     *   recipient_count: int,
     *   is_broadcast: bool,
     *   is_onesignal_segments: bool
     * }
     */
    public static function resolve(array $data, string $channel = 'push'): array
    {
        $targetMode = $data['target_mode'] ?? 'segments';

        if ($targetMode === 'individual') {
            $resolved = IndividualAudience::resolve(
                $data['individual_lookup'] ?? null,
                isset($data['individual_user_id']) ? (int) $data['individual_user_id'] : null,
            );

            if ($resolved['error']) {
                throw ValidationException::withMessages([
                    'individual_lookup' => $resolved['error'],
                ]);
            }

            $onesignalIds = $resolved['onesignal_ids'];
            $externalIds = $resolved['external_ids'];
            $emails = $resolved['emails'];

            $hasFcmDevice = $channel === 'push'
                && config('push.driver') === 'fcm'
                && $resolved['user']
                && PushDevice::query()->active()->where('app_user_id', $resolved['user']->id)->exists();

            if ($channel === 'push' && $onesignalIds === [] && $externalIds === [] && ! $hasFcmDevice) {
                throw ValidationException::withMessages([
                    'individual_lookup' => 'That user has no OneSignal id or external id for push.',
                ]);
            }

            if ($channel === 'email' && $emails === []) {
                throw ValidationException::withMessages([
                    'individual_lookup' => 'That recipient has no email address for Resend.',
                ]);
            }

            return [
                'target_mode' => 'individual',
                'segment_keys' => ['individual'],
                'tag_filters' => [],
                'segments' => IndividualAudience::audienceParts($resolved),
                'onesignal_ids' => $onesignalIds,
                'external_ids' => $externalIds,
                'emails' => $emails,
                'app_user_ids' => $resolved['user'] ? [(int) $resolved['user']->id] : [],
                'included_segments' => [],
                'audience_label' => $resolved['label'],
                'recipient_count' => 1,
                'is_broadcast' => false,
                'is_onesignal_segments' => false,
            ];
        }

        $segmentKeys = array_values(array_unique(array_filter(array_map('strval', (array) ($data['segment_keys'] ?? [])))));
        $tagFilters = SegmentCatalog::normalizeTagFilters($data['tag_filters'] ?? []);

        if (OneSignalNamedUsers::hasNameTag($tagFilters) && app(OneSignalService::class)->isConfigured()) {
            $stored = self::resolveFrozenMembers($data, $channel, true);
            if ($stored !== null) {
                return $stored;
            }

            throw ValidationException::withMessages([
                'segment_keys' => 'This audience has no matching people yet. Open it from Segments to refresh from OneSignal.',
            ]);
        }

        $frozen = self::resolveFrozenMembers($data, $channel);
        if ($frozen !== null) {
            return $frozen;
        }

        if ($segmentKeys === [] && $tagFilters === []) {
            throw ValidationException::withMessages([
                'segment_keys' => 'Select at least one segment or add a tag filter with a value.',
            ]);
        }

        if ($segmentKeys === []) {
            $segmentKeys = ['all'];
        }

        if ($channel === 'email' && OneSignalSegmentCatalog::hasOneSignalKeys($segmentKeys)) {
            $localised = LocalAudienceMapper::localise($segmentKeys, $tagFilters);
            $segmentKeys = $localised['segment_keys'];
            $tagFilters = $localised['tag_filters'];
        }

        if (OneSignalSegmentCatalog::hasOneSignalKeys($segmentKeys)) {
            $osKeys = array_values(array_filter(
                $segmentKeys,
                fn ($key) => OneSignalSegmentCatalog::isOneSignalKey((string) $key)
            ));
            $localKeys = array_values(array_filter(
                $segmentKeys,
                fn ($key) => ! OneSignalSegmentCatalog::isOneSignalKey((string) $key) && $key !== 'all'
            ));

            if ($localKeys !== [] || $tagFilters !== []) {
                throw ValidationException::withMessages([
                    'segment_keys' => 'OneSignal segments cannot be combined with Twosignal filters or tag rows. Use OneSignal segments alone (they OR together), or use local filters alone.',
                ]);
            }

            $names = OneSignalSegmentCatalog::namesFromKeys($osKeys);
            if ($names === []) {
                throw ValidationException::withMessages([
                    'segment_keys' => 'No matching OneSignal segments found. Refresh Segments and try again.',
                ]);
            }

            $parts = [];
            foreach ($osKeys as $key) {
                $segment = OneSignalSegmentCatalog::find((string) $key);
                if ($segment) {
                    $parts[] = [
                        'key' => $segment['key'],
                        'label' => $segment['name'],
                        'group' => 'OneSignal · '.$segment['group'],
                        'description' => $segment['description'],
                        'filters' => [],
                    ];
                }
            }

            return [
                'target_mode' => 'segments',
                'segment_keys' => $osKeys,
                'tag_filters' => [],
                'segments' => $parts,
                'onesignal_ids' => [],
                'external_ids' => [],
                'emails' => [],
                'included_segments' => $names,
                'audience_label' => 'OneSignal: '.implode(' or ', $names),
                'recipient_count' => 0,
                'is_broadcast' => true,
                'is_onesignal_segments' => true,
            ];
        }

        $segments = SegmentCatalog::resolveAudienceParts($segmentKeys, $tagFilters);
        $broadcastAll = SegmentCatalog::isBroadcastAll($segmentKeys, $tagFilters);
        $audienceLabel = SegmentCatalog::audienceLabel($segmentKeys, $tagFilters);
        $onesignalIds = [];

        if ($broadcastAll) {
            $recipientCount = SegmentCatalog::intersectionCount(['all'], []);
        } else {
            $onesignalIds = SegmentCatalog::resolveIntersectionOneSignalIds($segmentKeys, $tagFilters);
            if ($onesignalIds === []) {
                throw ValidationException::withMessages([
                    'segment_keys' => 'No recipients match the selected audience ('.$audienceLabel.').',
                ]);
            }
            $recipientCount = count($onesignalIds);
        }

        return [
            'target_mode' => 'segments',
            'segment_keys' => $segmentKeys,
            'tag_filters' => $tagFilters,
            'segments' => $segments,
            'onesignal_ids' => $onesignalIds,
            'external_ids' => [],
            'emails' => [],
            'included_segments' => [],
            'audience_label' => $audienceLabel,
            'recipient_count' => $recipientCount,
            'is_broadcast' => $broadcastAll,
            'is_onesignal_segments' => false,
        ];
    }

    /**
     * Use the saved OneSignal match when compose still has that audience's filters.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected static function resolveFrozenMembers(array $data, string $channel, bool $refreshIfNeeded = false): ?array
    {
        $id = $data['local_audience_id'] ?? null;
        if (! $id) {
            return null;
        }

        $audience = LocalAudience::query()->find($id);
        if ($audience === null) {
            return null;
        }

        if ($refreshIfNeeded && $audience->refreshesFromOneSignal() && ! $audience->isFrozen()) {
            try {
                $audience->refreshFromOneSignal();
            } catch (\Throwable $e) {
                throw ValidationException::withMessages([
                    'segment_keys' => $e->getMessage() !== '' ? $e->getMessage() : 'Could not refresh this audience from OneSignal.',
                ]);
            }
        }

        if (! $audience->isFrozen()) {
            return null;
        }

        $postedKeys = array_values(array_unique(array_filter(array_map('strval', (array) ($data['segment_keys'] ?? [])))));
        if ($postedKeys === []) {
            $postedKeys = ['all'];
        }
        $postedTags = SegmentCatalog::normalizeTagFilters($data['tag_filters'] ?? []);
        if (! self::sameRules($audience->keys(), $postedKeys, $audience->tags(), $postedTags)) {
            return null;
        }

        if ($audience->refreshesFromOneSignal() && SupabaseAudiences::membersTableReady()) {
            return self::resolveFrozenSupabaseMembers($audience, $channel);
        }

        $ids = $audience->legacyMemberIdsForSend();
        if ($ids === null) {
            return null;
        }

        if ($ids === []) {
            throw ValidationException::withMessages([
                'segment_keys' => 'No recipients match the selected audience ('.$audience->name.').',
            ]);
        }

        $users = AppUser::query()->whereIn('id', $ids)->get();
        $onesignalIds = $users->pluck('onesignal_id')->filter(fn ($value) => filled($value))->unique()->values()->all();
        if ($channel === 'push' && $onesignalIds === []) {
            throw ValidationException::withMessages([
                'segment_keys' => 'No recipients match the selected audience ('.$audience->name.').',
            ]);
        }

        return [
            'target_mode' => 'segments',
            'segment_keys' => $audience->keys(),
            'tag_filters' => $audience->tags(),
            'segments' => SegmentCatalog::resolveAudienceParts($audience->keys(), $audience->tags()),
            'onesignal_ids' => $onesignalIds,
            'external_ids' => [],
            'emails' => [],
            'included_segments' => [],
            'audience_label' => $audience->name,
            'recipient_count' => $channel === 'push' ? count($onesignalIds) : count($ids),
            'is_broadcast' => false,
            'is_onesignal_segments' => false,
            'app_user_ids' => $ids,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function resolveFrozenSupabaseMembers(LocalAudience $audience, string $channel): array
    {
        $members = $audience->members()->get();
        if ($members->isEmpty()) {
            throw ValidationException::withMessages([
                'segment_keys' => 'No recipients match the selected audience ('.$audience->name.').',
            ]);
        }

        $onesignalIds = $members->pluck('onesignal_player_id')->filter(fn ($value) => filled($value))->unique()->values()->all();
        $externalIds = $members->pluck('firebase_uid')->filter(fn ($value) => filled($value))->unique()->values()->all();

        $appUserIds = [];
        $emails = [];
        $matcher = app(OneSignalNamedUsers::class);
        foreach ($members as $member) {
            $row = [
                'firebase_uid' => $member->firebase_uid,
                'onesignal_player_id' => $member->onesignal_player_id,
                'revenuecat_id' => $member->revenuecat_id,
                'tags' => is_array($member->tags) ? $member->tags : [],
            ];
            $appUserId = $matcher->lookupAppUserId($row);
            if ($appUserId !== null) {
                $appUserIds[] = $appUserId;
            }
            $tagEmail = trim((string) ($row['tags']['bs_email'] ?? ''));
            if ($tagEmail !== '' && filter_var($tagEmail, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $tagEmail;
            }
        }

        if ($appUserIds !== []) {
            $emails = array_merge(
                $emails,
                AppUser::query()->whereIn('id', array_unique($appUserIds))->get()
                    ->map(fn (AppUser $user) => trim((string) (is_array($user->tags) ? ($user->tags['bs_email'] ?? '') : '')))
                    ->filter(fn (string $email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
                    ->all()
            );
        }

        $emails = array_values(array_unique($emails));

        if ($channel === 'push' && $onesignalIds === [] && $externalIds === []) {
            throw ValidationException::withMessages([
                'segment_keys' => 'No recipients match the selected audience ('.$audience->name.').',
            ]);
        }

        if ($channel === 'email' && $emails === [] && $appUserIds === []) {
            throw ValidationException::withMessages([
                'segment_keys' => 'No email recipients match the selected audience ('.$audience->name.').',
            ]);
        }

        return [
            'target_mode' => 'segments',
            'segment_keys' => $audience->keys(),
            'tag_filters' => $audience->tags(),
            'segments' => SegmentCatalog::resolveAudienceParts($audience->keys(), $audience->tags()),
            'onesignal_ids' => $onesignalIds,
            'external_ids' => $externalIds,
            'emails' => $emails,
            'included_segments' => [],
            'audience_label' => $audience->name,
            'recipient_count' => $channel === 'push'
                ? max(count($onesignalIds), count($externalIds))
                : max(count($emails), count(array_unique($appUserIds))),
            'is_broadcast' => false,
            'is_onesignal_segments' => false,
            'app_user_ids' => array_values(array_unique($appUserIds)),
        ];
    }

    /**
     * @param  list<string>  $leftKeys
     * @param  list<string>  $rightKeys
     * @param  list<array{key: string, value: string}>  $leftTags
     * @param  list<array{key: string, value: string}>  $rightTags
     */
    public static function sameRules(array $leftKeys, array $rightKeys, array $leftTags, array $rightTags): bool
    {
        $normalizeKeys = function (array $keys): array {
            $keys = array_values(array_unique($keys));
            sort($keys);

            return $keys;
        };
        $normalizeTags = function (array $tags): array {
            $lines = array_map(
                fn (array $tag) => strtolower($tag['key']).'='.$tag['value'],
                $tags
            );
            sort($lines);

            return $lines;
        };

        return $normalizeKeys($leftKeys) === $normalizeKeys($rightKeys)
            && $normalizeTags($leftTags) === $normalizeTags($rightTags);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formPayload(Request $request): array
    {
        return $request->except(['_token', '_method', 'confirmed']);
    }
}
