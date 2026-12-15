<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\OnesignalSubscription;
use App\Services\OneSignalService;
use App\Services\OneSignalSubscriptionMirror;
use App\Services\RevenueCatService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OneSignalNamedUsers
{
    /**
     * @return list<string>
     */
    public static function nameKeys(): array
    {
        return [
            'name',
            'first_name',
            'firstname',
            'full_name',
            'fullname',
            'last_name',
            'lastname',
            'bs_first_name',
            'bs_name',
            'bs_last_name',
            'display_name',
        ];
    }

    /**
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public static function hasNameTag(array $tagFilters): bool
    {
        foreach ($tagFilters as $tag) {
            if (in_array(strtolower((string) ($tag['key'] ?? '')), self::nameKeys(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Find OneSignal subscriptions whose name tags match and build audience
     * member rows for Supabase (no writes to central app_users).
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     * @return array{members: list<array<string, mixed>>, member_count: int, onesignal_count: int, imported: int, skipped: int}
     */
    public function resolve(array $segmentKeys, array $tagFilters, ?OneSignalService $oneSignal = null, bool $enrichFromRevenueCat = true): array
    {
        $oneSignal ??= app(OneSignalService::class);
        $nameFilters = [];
        $otherFilters = [];
        foreach ($tagFilters as $tag) {
            if (in_array(strtolower($tag['key']), self::nameKeys(), true)) {
                $nameFilters[] = $tag;
            } else {
                $otherFilters[] = $tag;
            }
        }

        $mirror = app(OneSignalSubscriptionMirror::class);
        if ($mirror->isReady()) {
            $hits = $this->matchingSubscriptionsFromMirror($nameFilters);
        } else {
            $path = $this->cachedExportPath($oneSignal);
            $hits = $this->matchingSubscriptionsFromPath($path, $nameFilters);
        }

        $built = $this->hitsToMembers($hits, $enrichFromRevenueCat);
        $members = $built['members'];

        if (! SegmentCatalog::isBroadcastAll($segmentKeys, $otherFilters)) {
            $allowed = SegmentCatalog::queryIntersection($segmentKeys, $otherFilters)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $members = array_values(array_filter(
                $members,
                fn (array $member) => $this->memberMatchesSegment($member, $allowed)
            ));
        }

        return [
            'members' => $members,
            'member_count' => count($members),
            'onesignal_count' => count($hits),
            'imported' => count($members),
            'skipped' => $built['skipped'],
        ];
    }

    /**
     * Substring search across OneSignal subscription export (cached ~15 minutes).
     *
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    public function searchByText(string $query, int $limit = 20, ?OneSignalService $oneSignal = null): array
    {
        $query = trim($query);
        if ($query === '' || $limit < 1) {
            return [];
        }

        $oneSignal ??= app(OneSignalService::class);
        if (! $oneSignal->isConfigured()) {
            return [];
        }

        $mirror = app(OneSignalSubscriptionMirror::class);
        if ($mirror->isReady()) {
            return $this->searchByTextFromMirror($query, $limit);
        }

        if (! app()->runningInConsole()) {
            return [];
        }

        if (mb_strlen($query) < 4) {
            return [];
        }

        try {
            $path = $this->cachedExportPath($oneSignal);
        } catch (\Throwable) {
            return [];
        }

        $needle = mb_strtolower($query);
        $handle = $this->openExportHandle($path);
        if ($handle === null) {
            return [];
        }

        try {
            return $this->scanExportForText($handle, $needle, $limit);
        } finally {
            $this->closeExportHandle($handle, $path);
        }
    }

    /**
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    public function searchByTextFromMirror(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '' || $limit < 1) {
            return [];
        }

        $like = '%'.$query.'%';
        $likeLower = '%'.mb_strtolower($query).'%';
        $driver = DB::connection()->getDriverName();

        $rows = OnesignalSubscription::query()
            ->where(function ($q) use ($like, $likeLower, $driver) {
                $q->where('display_name', 'like', $like)
                    ->orWhere('external_user_id', 'like', $like)
                    ->orWhere('onesignal_player_id', 'like', $like);

                if ($driver === 'sqlite') {
                    $q->orWhereRaw('lower(json_extract(tags, ?)) like ?', ['$.bs_email', $likeLower])
                        ->orWhereRaw('lower(json_extract(tags, ?)) like ?', ['$.email', $likeLower]);
                } elseif ($driver === 'pgsql') {
                    $q->orWhereRaw('lower(tags->>?) like ?', ['bs_email', $likeLower])
                        ->orWhereRaw('lower(tags->>?) like ?', ['email', $likeLower]);
                } else {
                    $q->orWhereRaw('lower(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) like ?', ['$.bs_email', $likeLower])
                        ->orWhereRaw('lower(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) like ?', ['$.email', $likeLower]);
                }
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $hits = [];
        foreach ($rows as $subscription) {
            $tags = is_array($subscription->tags) ? $subscription->tags : [];
            $hits[] = [
                'player_id' => trim((string) $subscription->onesignal_player_id),
                'external_id' => trim((string) ($subscription->external_user_id ?? '')),
                'name' => $subscription->display_name ?: $this->displayNameFromTags($tags),
                'tags' => $tags,
            ];
        }

        return $hits;
    }

    /**
     * @param  list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>  $hits
     * @return array{members: list<array<string, mixed>>, skipped: int}
     */
    public function membersFromHits(array $hits): array
    {
        return $this->hitsToMembers($hits);
    }

    public function cachedExportPath(?OneSignalService $oneSignal = null): string
    {
        $oneSignal ??= app(OneSignalService::class);
        $path = storage_path('app/cache/onesignal-subscriptions-export.csv');
        if (is_file($path) && filemtime($path) > time() - 900) {
            return $path;
        }

        $lock = Cache::lock('onesignal.subscriptions_export', 600);

        try {
            $lock->block(600);

            if (is_file($path) && filemtime($path) > time() - 900) {
                return $path;
            }

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }

            try {
                $export = $oneSignal->exportSubscriptionsCsv(['external_user_id']);
                $temp = $oneSignal->downloadExportToTempFile((string) ($export['csv_file_url'] ?? ''));
                if (! @rename($temp, $path)) {
                    copy($temp, $path);
                    @unlink($temp);
                }
            } catch (\Throwable $e) {
                if (is_file($path) && filesize($path) > 0) {
                    report($e);

                    return $path;
                }

                throw $e;
            }

            return $path;
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * @param  list<array{key: string, value: string}>  $nameFilters
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    public function matchingSubscriptions(string $csv, array $nameFilters): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, $csv);
        rewind($handle);

        try {
            return $this->scanExportHandle($handle, $nameFilters);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<array{key: string, value: string}>  $nameFilters
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    public function matchingSubscriptionsFromMirror(array $nameFilters): array
    {
        if ($nameFilters === []) {
            return [];
        }

        $hits = [];
        $seen = [];

        $query = OnesignalSubscription::query();
        if (config('database.default') === 'mysql') {
            foreach ($nameFilters as $filter) {
                $query->where(function ($query) use ($filter) {
                    foreach ($this->tagCandidatesForFilter(strtolower($filter['key'])) as $candidate) {
                        $path = '$."'.str_replace('"', '\\"', $candidate).'"';
                        $value = trim($filter['value']);
                        $prefix = in_array($candidate, ['bs_name', 'display_name', 'full_name', 'fullname'], true);

                        $query->orWhereRaw(
                            'LOWER(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) LIKE ?',
                            [$path, $this->sqlLike($value, $prefix)],
                        );
                    }
                });
            }
        }

        foreach ($query->orderBy('id')->get() as $subscription) {
            $tags = is_array($subscription->tags) ? $subscription->tags : [];
            if ($tags === [] || ! $this->subscriptionMatchesNameFilters($tags, $nameFilters)) {
                continue;
            }

            $playerId = trim((string) $subscription->onesignal_player_id);
            $externalId = trim((string) ($subscription->external_user_id ?? ''));
            $dedupe = $externalId !== '' ? 'e:'.$externalId : 'p:'.$playerId;
            if ($dedupe === 'p:' || isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;
            $hits[] = [
                'player_id' => $playerId,
                'external_id' => $externalId,
                'name' => $subscription->display_name ?: $this->displayNameFromTags($tags),
                'tags' => $tags,
            ];
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function tagCandidatesForFilter(string $filterKey): array
    {
        if (in_array($filterKey, ['last_name', 'lastname', 'bs_last_name'], true)) {
            return ['last_name', 'lastname', 'bs_last_name'];
        }

        if (in_array($filterKey, ['first_name', 'firstname', 'bs_first_name'], true)) {
            return ['first_name', 'firstname', 'bs_first_name'];
        }

        return [
            'bs_first_name',
            'first_name',
            'firstname',
            'bs_name',
            'display_name',
            'full_name',
            'fullname',
        ];
    }

    private function sqlLike(string $value, bool $prefix): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($value)));

        return $prefix ? $escaped.'%' : $escaped;
    }

    /**
     * @param  array<string, string>  $tags
     * @param  list<array{key: string, value: string}>  $nameFilters
     */
    public function subscriptionMatchesNameFilters(array $tags, array $nameFilters): bool
    {
        return $this->rowMatches($tags, $nameFilters);
    }

    /**
     * @param  array<string, string>  $tags
     */
    public function displayNameFromTags(array $tags): string
    {
        return $this->displayName($tags);
    }

    /**
     * @param  list<array{key: string, value: string}>  $nameFilters
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    public function matchingSubscriptionsFromPath(string $path, array $nameFilters): array
    {
        if (! is_file($path)) {
            return [];
        }

        $header = file_get_contents($path, false, null, 0, 2);
        $isGzip = $header !== false && str_starts_with($header, "\x1f\x8b");
        $handle = $isGzip ? gzopen($path, 'rb') : fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        try {
            return $this->scanExportHandle($handle, $nameFilters);
        } finally {
            $isGzip ? gzclose($handle) : fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<array{key: string, value: string}>  $nameFilters
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    private function scanExportHandle($handle, array $nameFilters): array
    {
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! is_array($header)) {
            return [];
        }

        $columns = [];
        foreach ($header as $index => $name) {
            $columns[strtolower(trim((string) $name))] = $index;
        }

        $idIndex = $columns['id'] ?? null;
        $externalIndex = $columns['external_user_id'] ?? ($columns['external_id'] ?? null);
        $tagsIndex = $columns['tags'] ?? null;
        if ($tagsIndex === null) {
            return [];
        }

        $seen = [];
        $hits = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $tags = $this->decodeTags((string) ($row[$tagsIndex] ?? ''));
            if ($tags === [] || ! $this->rowMatches($tags, $nameFilters)) {
                continue;
            }

            $playerId = $idIndex !== null ? trim((string) ($row[$idIndex] ?? '')) : '';
            $externalId = $externalIndex !== null ? trim((string) ($row[$externalIndex] ?? '')) : '';
            $dedupe = $externalId !== '' ? 'e:'.$externalId : 'p:'.$playerId;
            if ($dedupe === 'p:' || isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;
            $hits[] = [
                'player_id' => $playerId,
                'external_id' => $externalId,
                'name' => $this->displayName($tags),
                'tags' => $tags,
            ];
        }

        return $hits;
    }

    /**
     * @param  list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>  $hits
     * @return array{members: list<array<string, mixed>>, skipped: int}
     */
    private function hitsToMembers(array $hits, bool $enrichFromRevenueCat = true): array
    {
        $seen = [];
        $members = [];
        $skipped = 0;

        foreach ($hits as $hit) {
            $member = $this->memberFromHit($hit);
            if ($member === null) {
                $skipped++;

                continue;
            }

            $dedupe = ($member['firebase_uid'] ?? '').'|'.($member['onesignal_player_id'] ?? '');
            if ($dedupe === '|' || isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;
            $members[] = $enrichFromRevenueCat ? $this->enrichMemberFromRevenueCat($member) : $member;
        }

        return [
            'members' => $members,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<string, mixed>  $member
     * @return array<string, mixed>
     */
    private function enrichMemberFromRevenueCat(array $member): array
    {
        $revenueCat = app(RevenueCatService::class);
        if (! $revenueCat->isConfigured()) {
            return $member;
        }

        $tags = is_array($member['tags'] ?? null) ? $member['tags'] : [];
        try {
            $resolved = $revenueCat->resolveImportIdentity(
                isset($member['onesignal_player_id']) ? (string) $member['onesignal_player_id'] : null,
                isset($member['firebase_uid']) ? (string) $member['firebase_uid'] : null,
                $tags
            );
        } catch (\Throwable) {
            return $member;
        }

        if (($resolved['firebase_uid'] ?? null) !== null && $resolved['firebase_uid'] !== '') {
            $member['firebase_uid'] = $resolved['firebase_uid'];
        }
        if (($resolved['revenuecat_id'] ?? null) !== null && $resolved['revenuecat_id'] !== '') {
            $member['revenuecat_id'] = $resolved['revenuecat_id'];
        }
        if ($resolved['points'] !== null) {
            $tags['brick_points'] = (string) $resolved['points'];
        }
        if (($resolved['points_user_id'] ?? null) !== null && $resolved['points_user_id'] !== '') {
            $tags['points_user_id'] = (string) $resolved['points_user_id'];
        }
        if (($resolved['country'] ?? null) !== null && $resolved['country'] !== '') {
            $tags['country'] = (string) $resolved['country'];
        }
        if (($resolved['currency'] ?? null) !== null && $resolved['currency'] !== '') {
            $member['currency'] = (string) $resolved['currency'];
            $tags['currency'] = (string) $resolved['currency'];
        }
        if (($resolved['product_id'] ?? null) !== null && $resolved['product_id'] !== '') {
            $member['product_id'] = (string) $resolved['product_id'];
            $tags['product_id'] = (string) $resolved['product_id'];
        }
        $member['tags'] = $tags;

        return $member;
    }

    /**
     * @param  array{player_id: string, external_id: string, name: string, tags: array<string, string>}  $hit
     * @return array<string, mixed>|null
     */
    private function memberFromHit(array $hit): ?array
    {
        $firebase = $this->tagValue($hit['tags'], ['firebase_uid', 'firebase_id', 'firebaseuid', 'uid']);
        if ($firebase === null && $hit['external_id'] !== '') {
            $firebase = $hit['external_id'];
        }

        if ($firebase === null && $hit['player_id'] === '') {
            return null;
        }

        return [
            'firebase_uid' => $firebase,
            'onesignal_player_id' => $hit['player_id'] !== '' ? $hit['player_id'] : null,
            'revenuecat_id' => $this->tagValue($hit['tags'], ['revenuecat_id', 'rc_id', 'revenuecat', 'revenuecat_user_id', 'rc_external_id']),
            'display_name' => $hit['name'] !== '' ? $hit['name'] : ($firebase ?? $hit['player_id']),
            'tags' => $hit['tags'],
        ];
    }

    /**
     * @param  array<string, mixed>  $member
     * @param  list<int>  $allowedAppUserIds
     */
    private function memberMatchesSegment(array $member, array $allowedAppUserIds): bool
    {
        $appUserId = $this->lookupAppUserId($member);
        if ($appUserId === null) {
            return false;
        }

        return in_array($appUserId, $allowedAppUserIds, true);
    }

    /**
     * @param  array<string, mixed>  $member
     */
    public function lookupAppUserId(array $member): ?int
    {
        $firebase = trim((string) ($member['firebase_uid'] ?? ''));
        $player = trim((string) ($member['onesignal_player_id'] ?? ''));
        $revenueCat = trim((string) ($member['revenuecat_id'] ?? ''));

        $query = AppUser::query();
        $query->where(function ($q) use ($firebase, $player, $revenueCat) {
            if ($firebase !== '') {
                $q->orWhere('user_id', $firebase)->orWhere('tags->firebase_uid', $firebase);
            }
            if ($player !== '') {
                $q->orWhere('onesignal_id', $player);
            }
            if ($revenueCat !== '') {
                $q->orWhere('revenuecat_id', $revenueCat);
            }
        });

        $id = $query->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param  array{player_id: string, external_id: string, name: string, tags: array<string, string>}  $hit
     */
    private function preferredUserId(array $hit): string
    {
        $firebase = $this->tagValue($hit['tags'], ['firebase_uid', 'firebase_id', 'firebaseuid', 'uid']);
        if ($firebase !== null) {
            return $firebase;
        }
        if ($hit['external_id'] !== '') {
            return $hit['external_id'];
        }
        if ($hit['player_id'] !== '') {
            return 'os:'.$hit['player_id'];
        }

        return '';
    }

    /**
     * @param  array{player_id: string, external_id: string, name: string, tags: array<string, string>}  $hit
     * @return list<string>
     */
    private function identityValues(array $hit): array
    {
        $values = [];
        if ($hit['external_id'] !== '') {
            $values[] = $hit['external_id'];
        }
        foreach (['firebase_uid', 'firebase_id', 'firebaseuid', 'uid', 'user_id', 'revenuecat_id', 'rc_id', 'revenuecat', 'revenuecat_user_id', 'rc_external_id'] as $key) {
            $value = trim((string) ($hit['tags'][$key] ?? ''));
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * @param  array<string, string>  $tags
     * @param  list<string>  $keys
     */
    private function tagValue(array $tags, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $tags
     */
    private function displayName(array $tags): string
    {
        foreach (['bs_name', 'display_name', 'full_name', 'fullname', 'name'] as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '' && ! in_array(strtolower($value), ['get_started_clicked'], true)) {
                return $value;
            }
        }

        $first = trim((string) ($tags['bs_first_name'] ?? $tags['first_name'] ?? $tags['firstname'] ?? ''));
        $last = trim((string) ($tags['bs_last_name'] ?? $tags['last_name'] ?? $tags['lastname'] ?? ''));

        return trim($first.' '.$last);
    }

    /**
     * @return array<string, string>
     */
    private function decodeTags(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            $decoded = json_decode(stripslashes($raw), true);
        }
        if (! is_array($decoded)) {
            return [];
        }

        $tags = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || $key === '' || is_array($value)) {
                continue;
            }
            $tags[strtolower($key)] = trim((string) $value);
        }

        return $tags;
    }

    /**
     * @param  array<string, string>  $tags
     * @param  list<array{key: string, value: string}>  $nameFilters
     */
    private function rowMatches(array $tags, array $nameFilters): bool
    {
        foreach ($nameFilters as $filter) {
            if (! $this->filterMatchesTags($tags, strtolower($filter['key']), trim($filter['value']))) {
                return false;
            }
        }

        return $nameFilters !== [];
    }

    /**
     * Brick Search stores people names on bs_* / display_name tags, not the generic name tag.
     *
     * @param  array<string, string>  $tags
     */
    private function filterMatchesTags(array $tags, string $filterKey, string $wanted): bool
    {
        if ($wanted === '') {
            return false;
        }

        if (in_array($filterKey, ['last_name', 'lastname', 'bs_last_name'], true)) {
            foreach (['last_name', 'lastname', 'bs_last_name'] as $candidate) {
                $stored = $tags[$candidate] ?? '';
                if ($stored !== '' && strcasecmp($stored, $wanted) === 0) {
                    return true;
                }
            }

            return false;
        }

        if (in_array($filterKey, ['first_name', 'firstname', 'bs_first_name'], true)) {
            foreach (['first_name', 'firstname', 'bs_first_name'] as $candidate) {
                $stored = $tags[$candidate] ?? '';
                if ($stored !== '' && strcasecmp($stored, $wanted) === 0) {
                    return true;
                }
            }

            return false;
        }

        foreach (['bs_first_name', 'first_name', 'firstname'] as $candidate) {
            $stored = $tags[$candidate] ?? '';
            if ($stored !== '' && strcasecmp($stored, $wanted) === 0) {
                return true;
            }
        }

        foreach (['bs_name', 'display_name', 'full_name', 'fullname'] as $candidate) {
            $stored = $tags[$candidate] ?? '';
            if ($stored !== '' && $this->nameEquals($stored, $wanted, true)) {
                return true;
            }
        }

        return false;
    }

    private function nameEquals(string $stored, string $wanted, bool $allowGivenName): bool
    {
        if (strcasecmp($stored, $wanted) === 0) {
            return true;
        }

        if (! $allowGivenName) {
            return false;
        }

        return (bool) preg_match('/^'.preg_quote($wanted, '/').'\b/iu', $stored);
    }

    /**
     * @return resource|null
     */
    private function openExportHandle(string $path)
    {
        if (! is_file($path)) {
            return null;
        }

        $header = file_get_contents($path, false, null, 0, 2);
        $isGzip = $header !== false && str_starts_with($header, "\x1f\x8b");

        return $isGzip ? gzopen($path, 'rb') : fopen($path, 'rb');
    }

    /**
     * @param  resource  $handle
     */
    private function closeExportHandle($handle, string $path): void
    {
        $header = file_get_contents($path, false, null, 0, 2);
        $isGzip = $header !== false && str_starts_with($header, "\x1f\x8b");
        $isGzip ? gzclose($handle) : fclose($handle);
    }

    /**
     * @param  resource  $handle
     * @return list<array{player_id: string, external_id: string, name: string, tags: array<string, string>}>
     */
    private function scanExportForText($handle, string $needle, int $limit): array
    {
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! is_array($header)) {
            return [];
        }

        $columns = [];
        foreach ($header as $index => $name) {
            $columns[strtolower(trim((string) $name))] = $index;
        }

        $idIndex = $columns['id'] ?? null;
        $externalIndex = $columns['external_user_id'] ?? ($columns['external_id'] ?? null);
        $tagsIndex = $columns['tags'] ?? null;
        if ($tagsIndex === null) {
            return [];
        }

        $seen = [];
        $hits = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (count($hits) >= $limit) {
                break;
            }

            $tags = $this->decodeTags((string) ($row[$tagsIndex] ?? ''));
            if ($tags === []) {
                continue;
            }

            $playerId = $idIndex !== null ? trim((string) ($row[$idIndex] ?? '')) : '';
            $externalId = $externalIndex !== null ? trim((string) ($row[$externalIndex] ?? '')) : '';
            $display = $this->displayName($tags);
            $email = mb_strtolower(trim((string) ($tags['bs_email'] ?? $tags['email'] ?? '')));

            $haystack = mb_strtolower(implode(' ', array_filter([
                $display,
                $email,
                $externalId,
                $playerId,
            ])));

            if ($haystack === '' || ! str_contains($haystack, $needle)) {
                continue;
            }

            $dedupe = $externalId !== '' ? 'e:'.$externalId : 'p:'.$playerId;
            if ($dedupe === 'p:' || isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;
            $hits[] = [
                'player_id' => $playerId,
                'external_id' => $externalId,
                'name' => $display,
                'tags' => $tags,
            ];
        }

        return $hits;
    }
}
