<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Support\OneSignalNamedUsers;
use App\Support\SubscriberStatus;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class AppUserOneSignalSync
{
    public function __construct(
        protected OneSignalService $oneSignal,
        protected OneSignalNamedUsers $namedUsers,
        protected RevenueCatService $revenueCat,
    ) {}

    /**
     * Resolve a lookup string to a local app_users row, importing from OneSignal when needed.
     */
    public function importByLookup(string $lookup): ?AppUser
    {
        $lookup = trim($lookup);
        if ($lookup === '') {
            return null;
        }

        $existing = AppUser::query()
            ->where('user_id', $lookup)
            ->orWhere('onesignal_id', $lookup)
            ->orWhere('revenuecat_id', $lookup)
            ->first();

        if ($existing) {
            return $existing;
        }

        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            $fromMember = $this->findAudienceMemberByEmail($lookup);
            if ($fromMember) {
                return $this->upsertFromAudienceMember($fromMember, true);
            }

            $fromRevenueCat = $this->importFromRevenueCatEmail($lookup);
            if ($fromRevenueCat) {
                return $fromRevenueCat;
            }
        }

        if ($this->oneSignal->isConfigured() && $this->lookupLooksLikeOneSignalAlias($lookup)) {
            $remote = $this->fetchRemoteByLookup($lookup);
            if ($remote !== null) {
                return $this->upsertFromRemote($remote);
            }
        }

        $member = $this->findAudienceMemberByText($lookup);
        if ($member) {
            return $this->upsertFromAudienceMember($member, true);
        }

        if ($this->oneSignal->isConfigured() && mb_strlen($lookup) >= 4) {
            $hits = $this->namedUsers->searchByText($lookup, 3);
            if (count($hits) === 1) {
                $built = $this->namedUsers->membersFromHits($hits);

                return $this->upsertFromMemberPayload($built['members'][0] ?? null, true);
            }
        }

        return null;
    }

    /**
     * Merge RevenueCat / OneSignal / audience-member data for preview (persists tag improvements).
     */
    public function hydrateForPreview(AppUser $user): AppUser
    {
        $tags = is_array($user->tags) ? $user->tags : [];

        if (! filled($user->name)) {
            $name = trim((string) ($tags['bs_name'] ?? $tags['name'] ?? ''));
            if ($name !== '') {
                $user->name = $name;
            }
        }

        $member = AudienceMember::latestForUser($user, (string) ($user->revenuecat_id ?: $user->user_id ?: ''));
        if ($member) {
            $memberTags = is_array($member->tags) ? $member->tags : [];
            $tags = array_merge($memberTags, $tags);
            if (! filled($user->name) && filled($member->display_name)) {
                $user->name = (string) $member->display_name;
            }
        }

        if ($this->revenueCat->isConfigured()) {
            try {
                $resolved = $this->revenueCat->resolveImportIdentity(
                    $user->onesignal_id,
                    $user->user_id,
                    $tags
                );
                if (filled($resolved['firebase_uid'] ?? null) && ! filled($user->user_id)) {
                    $user->user_id = (string) $resolved['firebase_uid'];
                }
                if (filled($resolved['revenuecat_id'] ?? null)) {
                    $user->revenuecat_id = (string) $resolved['revenuecat_id'];
                }
                foreach ([
                    'brick_points' => isset($resolved['points']) ? (string) $resolved['points'] : null,
                    'points_user_id' => $resolved['points_user_id'] ?? null,
                    'country' => $resolved['country'] ?? null,
                    'currency' => $resolved['currency'] ?? null,
                    'product_id' => $resolved['product_id'] ?? null,
                ] as $key => $value) {
                    if ($value !== null && $value !== '') {
                        $tags[$key] = $value;
                    }
                }

                $customer = null;
                $email = strtolower(trim((string) ($tags['bs_email'] ?? '')));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $customer = $this->revenueCat->customerByEmail($email);
                }
                if ($customer === null && filled($user->revenuecat_id)) {
                    $customer = $this->revenueCat->customerById((string) $user->revenuecat_id);
                }
                if ($customer === null && filled($user->user_id)) {
                    $customer = $this->revenueCat->customerById((string) $user->user_id);
                }
                if ($customer !== null) {
                    $tags = array_merge($tags, $this->revenueCat->planTagsFromCustomer($customer));
                    $displayName = $this->usablePersonName(
                        $this->revenueCat->displayNameFromCustomer($customer),
                        $user->user_id,
                    );
                    if ($displayName !== null && $this->usablePersonName($user->name, $user->user_id) === null) {
                        $user->name = $displayName;
                    }
                    if ($displayName !== null) {
                        foreach (['bs_name', 'name'] as $key) {
                            if ($this->usablePersonName($tags[$key] ?? null, $user->user_id) === null) {
                                $tags[$key] = $displayName;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Preview still works with local tags.
            }
        }

        if ($this->oneSignal->isConfigured()) {
            try {
                $remote = $this->fetchRemoteForUser($user);
                if ($remote !== null) {
                    $changes = $this->mapRemoteUpdates($user, $remote);
                    if (isset($changes['tags']) && is_array($changes['tags'])) {
                        foreach ($changes['tags'] as $key => $value) {
                            if (($value === null || $value === '') && filled($tags[$key] ?? null)) {
                                continue;
                            }
                            $tags[$key] = $value;
                        }
                    }
                    unset($changes['tags']);
                    if ($changes !== []) {
                        $user->fill($changes);
                    }
                }
            } catch (\Throwable) {
                // ignore
            }
        }

        $user->tags = $tags;
        $user->is_subscriber = SubscriberStatus::isActiveFromTags($tags);
        $user->save();

        return $user->fresh();
    }

    private function usablePersonName(mixed $name, ?string $userId): ?string
    {
        $name = trim((string) $name);
        if ($name === '' || strcasecmp($name, 'Collector') === 0 || strcasecmp($name, 'Unknown') === 0) {
            return null;
        }

        $userId = trim((string) $userId);
        if ($userId !== '' && strcasecmp($name, $userId) === 0) {
            return null;
        }

        return $name;
    }

    public function upsertFromAudienceMember(AudienceMember $member, bool $refreshFromOneSignal = false): ?AppUser
    {
        $payload = [
            'firebase_uid' => $member->firebase_uid,
            'onesignal_player_id' => $member->onesignal_player_id,
            'revenuecat_id' => $member->revenuecat_id,
            'display_name' => $member->display_name,
            'tags' => is_array($member->tags) ? $member->tags : [],
        ];

        return $this->upsertFromMemberPayload($payload, $refreshFromOneSignal);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function upsertFromMemberPayload(?array $payload, bool $refreshFromOneSignal = false): ?AppUser
    {
        if ($payload === null || $payload === []) {
            return null;
        }

        $firebase = trim((string) ($payload['firebase_uid'] ?? ''));
        $playerId = trim((string) ($payload['onesignal_player_id'] ?? ''));
        $tags = is_array($payload['tags'] ?? null) ? $payload['tags'] : [];

        $user = null;
        if ($firebase !== '') {
            $user = AppUser::query()->where('user_id', $firebase)->first();
        }
        if ($user === null && $playerId !== '') {
            $user = AppUser::query()->where('onesignal_id', $playerId)->first();
        }

        if ($user === null) {
            if ($firebase === '' && $playerId === '') {
                return null;
            }
            $user = new AppUser([
                'user_id' => $firebase !== '' ? $firebase : null,
                'onesignal_id' => $playerId !== '' ? $playerId : null,
            ]);
        }

        $displayName = trim((string) ($payload['display_name'] ?? ''));
        if ($displayName !== '' && (! filled($user->name) || $user->name === $user->user_id)) {
            $user->name = $displayName;
        }

        $revenueCat = trim((string) ($payload['revenuecat_id'] ?? ''));
        if ($revenueCat !== '') {
            $user->revenuecat_id = $revenueCat;
        }

        $mergedTags = array_merge(is_array($user->tags) ? $user->tags : [], $tags);
        $user->tags = $mergedTags;
        $user->is_subscriber = SubscriberStatus::isActiveFromTags($mergedTags);
        $user->save();

        if ($refreshFromOneSignal && $this->oneSignal->isConfigured()) {
            $remote = $this->fetchRemoteForUser($user);
            if ($remote !== null) {
                $changes = $this->mapRemoteUpdates($user, $remote);
                if ($changes !== []) {
                    $user->fill($changes);
                    $user->save();
                }
            }
        }

        return $user->fresh();
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    public function upsertFromRemote(array $remote): AppUser
    {
        $identity = is_array($remote['identity'] ?? null) ? $remote['identity'] : [];
        $firebase = trim((string) ($identity['external_id'] ?? ''));
        $onesignalId = trim((string) ($identity['onesignal_id'] ?? ''));

        $user = null;
        if ($firebase !== '') {
            $user = AppUser::query()->where('user_id', $firebase)->first();
        }
        if ($user === null && $onesignalId !== '') {
            $user = AppUser::query()->where('onesignal_id', $onesignalId)->first();
        }

        if ($user === null) {
            if ($firebase === '' && $onesignalId === '') {
                return null;
            }
            $user = new AppUser([
                'user_id' => $firebase !== '' ? $firebase : null,
                'onesignal_id' => $onesignalId !== '' ? $onesignalId : null,
            ]);
        }

        $user->fill($this->mapRemoteUpdates($user, $remote));
        $user->save();

        return $user->fresh();
    }

    /**
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    public function mapRemoteUpdates(AppUser $appUser, array $remote): array
    {
        $properties = is_array($remote['properties'] ?? null) ? $remote['properties'] : [];
        $identity = is_array($remote['identity'] ?? null) ? $remote['identity'] : [];
        $subscriptions = is_array($remote['subscriptions'] ?? null) ? $remote['subscriptions'] : [];

        $remoteTags = is_array($properties['tags'] ?? null) ? $properties['tags'] : [];
        $existingTags = is_array($appUser->tags) ? $appUser->tags : [];

        $emailFromSub = $this->emailFromSubscriptions($subscriptions);
        $mergedTags = array_merge($existingTags, $this->normalizeTags($remoteTags));

        if ($emailFromSub !== null && (! isset($mergedTags['bs_email']) || $mergedTags['bs_email'] === '')) {
            $mergedTags['bs_email'] = $emailFromSub;
        }

        if (! isset($mergedTags['name']) && filled($appUser->name)) {
            $mergedTags['name'] = $appUser->name;
        }

        $changes = [];

        $remoteOnesignalId = trim((string) ($identity['onesignal_id'] ?? ''));
        if ($remoteOnesignalId !== '' && $remoteOnesignalId !== (string) $appUser->onesignal_id) {
            $changes['onesignal_id'] = $remoteOnesignalId;
        }

        $externalId = trim((string) ($identity['external_id'] ?? ''));
        if ($externalId !== '' && (! filled($appUser->user_id) || $appUser->user_id === '')) {
            $changes['user_id'] = $externalId;
        }

        $firstActive = $this->timestampFromUnix($properties['first_active'] ?? null);
        if ($firstActive !== null && ($appUser->first_seen === null || $firstActive->lt($appUser->first_seen))) {
            $changes['first_seen'] = $firstActive;
        }

        $lastActive = $this->timestampFromUnix($properties['last_active'] ?? null);
        if ($lastActive !== null && ($appUser->last_seen === null || $lastActive->gt($appUser->last_seen))) {
            $changes['last_seen'] = $lastActive;
        }

        $platform = $this->platformFromSubscriptions($subscriptions);
        if ($platform !== null && $platform !== $appUser->platform) {
            $changes['platform'] = $platform;
        }

        $nameFromTags = isset($mergedTags['name']) ? trim((string) $mergedTags['name']) : '';
        if ($nameFromTags !== '' && (! filled($appUser->name) || $appUser->name === $appUser->user_id)) {
            $changes['name'] = $nameFromTags;
        }

        $theme = $this->tagString($mergedTags, ['favourite_theme', 'favorite_theme', 'theme']);
        if ($theme !== null && $theme !== (string) $appUser->favourite_theme) {
            $changes['favourite_theme'] = $theme;
        }

        $revenueCat = $this->tagString($mergedTags, ['revenuecat_id', 'rc_id', 'revenuecat', 'revenuecat_user_id', 'rc_external_id']);
        if ($revenueCat !== null && $revenueCat !== (string) $appUser->revenuecat_id) {
            $changes['revenuecat_id'] = $revenueCat;
        }

        $isSubscriber = SubscriberStatus::isActiveFromTags($mergedTags);
        if ((bool) $appUser->is_subscriber !== $isSubscriber) {
            $changes['is_subscriber'] = $isSubscriber;
        }

        if ($this->tagsDiffer($existingTags, $mergedTags)) {
            $changes['tags'] = $mergedTags;
        }

        return $changes;
    }

    protected function importFromRevenueCatEmail(string $email): ?AppUser
    {
        if (! $this->revenueCat->isConfigured()) {
            return null;
        }

        try {
            $customer = $this->revenueCat->customerByEmail($email);
        } catch (\Throwable) {
            return null;
        }

        if ($customer === null) {
            return null;
        }

        $onesignalId = $this->revenueCat->onesignalPlayerIdFromCustomer($customer);
        $firebase = $this->revenueCat->firebaseUidFromCustomer($customer);
        $revenueCatId = trim((string) ($customer['id'] ?? ''));

        try {
            $resolved = $this->revenueCat->resolveImportIdentity(
                $onesignalId,
                $firebase,
                ['bs_email' => $email]
            );
        } catch (\Throwable) {
            $resolved = [
                'firebase_uid' => $firebase,
                'revenuecat_id' => $revenueCatId !== '' ? $revenueCatId : null,
                'points' => null,
                'points_user_id' => null,
                'country' => null,
                'currency' => null,
                'product_id' => null,
            ];
        }

        $firebase = $resolved['firebase_uid'] ?? $firebase;
        $tags = array_filter([
            'bs_email' => $email,
            'name' => $this->revenueCat->displayNameFromCustomer($customer),
            'revenuecat_id' => $resolved['revenuecat_id'] ?? $revenueCatId,
            'brick_points' => isset($resolved['points']) ? (string) $resolved['points'] : null,
            'points_user_id' => $resolved['points_user_id'] ?? null,
            'country' => $resolved['country'] ?? null,
            'currency' => $resolved['currency'] ?? null,
            'product_id' => $resolved['product_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $user = $this->upsertFromMemberPayload([
            'firebase_uid' => $firebase,
            'onesignal_player_id' => $onesignalId,
            'revenuecat_id' => $resolved['revenuecat_id'] ?? $revenueCatId,
            'display_name' => $this->revenueCat->displayNameFromCustomer($customer),
            'tags' => $tags,
        ], true);

        if ($user === null) {
            return null;
        }

        return $this->hydrateForPreview($user);
    }

    /**
     * Whether a lookup is specific enough to hit OneSignal/RevenueCat import APIs (not partial display names).
     */
    public function lookupWarrantsRemoteImport(string $lookup): bool
    {
        $lookup = trim($lookup);
        if ($lookup === '') {
            return false;
        }

        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            return true;
        }

        return $this->lookupLooksLikeOneSignalAlias($lookup);
    }

    protected function lookupLooksLikeOneSignalAlias(string $lookup): bool
    {
        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (preg_match('/\s/u', $lookup)) {
            return false;
        }

        if ($this->isOnesignalUuid($lookup)) {
            return true;
        }

        if (ctype_digit($lookup)) {
            return true;
        }

        return strlen($lookup) >= 18 && (bool) preg_match('/^[A-Za-z0-9._:-]+$/', $lookup);
    }

    protected function isOnesignalUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchRemoteByLookup(string $lookup): ?array
    {
        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $remote = $this->oneSignal->viewUserOrNull('external_id', $lookup);
        if ($remote !== null) {
            return $remote;
        }

        if ($this->isOnesignalUuid($lookup)) {
            return $this->oneSignal->viewUserOrNull('onesignal_id', $lookup);
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchRemoteForUser(AppUser $user): ?array
    {
        $onesignalId = trim((string) ($user->onesignal_id ?? ''));
        if ($onesignalId !== '') {
            $remote = $this->oneSignal->viewUserOrNull('onesignal_id', $onesignalId);
            if ($remote !== null) {
                return $remote;
            }
        }

        $externalId = trim((string) ($user->user_id ?? ''));
        if ($externalId !== '') {
            return $this->oneSignal->viewUserOrNull('external_id', $externalId);
        }

        return null;
    }

    protected function findAudienceMemberByEmail(string $email): ?AudienceMember
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('audience_members')) {
            return null;
        }

        $email = strtolower(trim($email));
        $driver = AudienceMember::query()->getConnection()->getDriverName();

        return AudienceMember::query()
            ->where(function ($q) use ($email, $driver) {
                if ($driver === 'sqlite') {
                    $q->orWhereRaw('lower(json_extract(tags, ?)) = ?', ['$.bs_email', $email])
                        ->orWhereRaw('lower(json_extract(tags, ?)) = ?', ['$.email', $email]);
                } elseif ($driver === 'pgsql') {
                    $q->orWhereRaw('lower(tags->>?) = ?', ['bs_email', $email])
                        ->orWhereRaw('lower(tags->>?) = ?', ['email', $email]);
                } else {
                    $q->orWhereRaw('lower(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) = ?', ['$.bs_email', $email])
                        ->orWhereRaw('lower(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) = ?', ['$.email', $email]);
                }
            })
            ->orderByDesc('updated_at')
            ->first();
    }

    protected function findAudienceMemberByText(string $lookup): ?AudienceMember
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('audience_members')) {
            return null;
        }

        return AudienceMember::query()
            ->search($lookup)
            ->orderByDesc('updated_at')
            ->first();
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    protected function emailFromSubscriptions(array $subscriptions): ?string
    {
        foreach ($subscriptions as $sub) {
            $type = strtolower((string) ($sub['type'] ?? ''));
            if ($type !== 'email') {
                continue;
            }
            $token = trim((string) ($sub['token'] ?? ''));
            if ($token !== '' && filter_var($token, FILTER_VALIDATE_EMAIL)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    protected function platformFromSubscriptions(array $subscriptions): ?string
    {
        foreach ($subscriptions as $sub) {
            $type = strtolower((string) ($sub['type'] ?? ''));
            if (str_contains($type, 'ios') || $type === 'safari') {
                return 'ios';
            }
            if (str_contains($type, 'android') || str_contains($type, 'huawei') || str_contains($type, 'fireos')) {
                return 'android';
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @return array<string, mixed>
     */
    protected function normalizeTags(array $tags): array
    {
        $out = [];
        foreach ($tags as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            if (is_bool($value)) {
                $out[$key] = $value ? 'true' : 'false';
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = $value === null ? null : (string) $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  list<string>  $keys
     */
    protected function tagString(array $tags, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $tags)) {
                continue;
            }
            $value = trim((string) $tags[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    protected function timestampFromUnix(mixed $value): ?CarbonInterface
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0' || ! is_numeric($value)) {
            return null;
        }

        $unix = (int) $value;

        return $unix > 0 ? Carbon::createFromTimestamp($unix) : null;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    protected function tagsDiffer(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return json_encode($a) !== json_encode($b);
    }
}
