<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\LocalAudience;
use App\Services\AppUserOneSignalSync;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
class PreviewAudienceUsers
{
    /**
     * @return array<string, mixed>
     */
    public static function validationRules(): array
    {
        return [
            'target_mode' => ['nullable', 'in:segments,individual'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string'],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string'],
            'tag_filters.*.value' => ['nullable', 'string'],
            'individual_lookup' => ['nullable', 'string', 'max:255'],
            'individual_user_id' => ['nullable', 'integer', 'exists:app_users,id'],
            'local_audience_id' => ['nullable', 'integer', MessageAudience::localAudienceIdRule()],
        ];
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public static function audienceFromRequest(Request $request, array $defaults = []): array
    {
        $segmentKeys = old('segment_keys', $defaults['segment_keys'] ?? ['all']);
        if (! is_array($segmentKeys) || $segmentKeys === []) {
            $segmentKeys = ['all'];
        }

        $tagFilters = old('tag_filters', $defaults['tag_filters'] ?? [['key' => '', 'value' => '']]);
        if (! is_array($tagFilters)) {
            $tagFilters = [['key' => '', 'value' => '']];
        }

        return [
            'target_mode' => old('target_mode', $defaults['target_mode'] ?? 'segments'),
            'segment_keys' => array_values(array_unique(array_filter($segmentKeys))),
            'tag_filters' => SegmentCatalog::normalizeTagFilters($tagFilters),
            'individual_lookup' => trim((string) old('individual_lookup', $defaults['individual_lookup'] ?? '')),
            'individual_user_id' => old('individual_user_id', $defaults['individual_user_id'] ?? null),
            'local_audience_id' => old('local_audience_id', $defaults['local_audience_id'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function hasScope(array $data): bool
    {
        if (($data['target_mode'] ?? null) === 'individual') {
            return ($data['individual_lookup'] ?? '') !== ''
                || ! empty($data['individual_user_id']);
        }

        if (($data['target_mode'] ?? null) === 'segments') {
            return array_key_exists('segment_keys', $data)
                || array_key_exists('tag_filters', $data)
                || ! empty($data['local_audience_id']);
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, AppUser>
     */
    public static function sample(array $data, int $limit = 25, ?string $search = null): Collection
    {
        if (($data['target_mode'] ?? 'segments') === 'individual') {
            return static::individualUsers($data);
        }

        $query = static::segmentQuery($data);
        if ($query === null) {
            return collect();
        }

        if ($search !== null && trim($search) !== '') {
            $query->search(trim($search));
        }

        return $query
            ->select(['id', 'name', 'user_id', 'tags'])
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function resolvePreviewUser(array $data, ?int $userId = null, ?string $lookup = null): ?AppUser
    {
        if (($data['target_mode'] ?? 'segments') === 'individual') {
            $resolved = IndividualAudience::resolve(
                $lookup ?? ($data['individual_lookup'] ?? null),
                $userId ?? (isset($data['individual_user_id']) ? (int) $data['individual_user_id'] : null),
            );

            return $resolved['user'];
        }

        if ($userId) {
            $user = AppUser::query()->find($userId);
            if ($user && static::allowsUser($data, $user)) {
                return $user;
            }
        }

        $lookup = trim((string) ($lookup ?? ''));
        if ($lookup !== '') {
            $byLookup = IndividualAudience::findByLookup($lookup);
            if ($byLookup && static::allowsUser($data, $byLookup)) {
                return $byLookup;
            }
        }

        return static::sample($data, 1)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function allowsUser(array $data, AppUser $user): bool
    {
        if (($data['target_mode'] ?? 'segments') === 'individual') {
            $resolved = IndividualAudience::resolve(
                $data['individual_lookup'] ?? null,
                isset($data['individual_user_id']) ? (int) $data['individual_user_id'] : null,
            );
            if ($resolved['user']) {
                return (int) $resolved['user']->id === (int) $user->id;
            }

            return false;
        }

        $query = static::segmentQuery($data);
        if ($query === null) {
            return false;
        }

        return $query->whereKey($user->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, AppUser>
     */
    private static function individualUsers(array $data): Collection
    {
        $resolved = IndividualAudience::resolve(
            $data['individual_lookup'] ?? null,
            isset($data['individual_user_id']) ? (int) $data['individual_user_id'] : null,
        );

        if ($resolved['user']) {
            return collect([$resolved['user']]);
        }

        $lookup = trim((string) ($data['individual_lookup'] ?? ''));
        if ($lookup !== '' && filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            $imported = app(AppUserOneSignalSync::class)->importByLookup($lookup);
            if ($imported) {
                return collect([$imported]);
            }
        }

        return collect();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function segmentQuery(array $data): ?Builder
    {
        $keys = array_values(array_unique($data['segment_keys'] ?? ['all']));
        if ($keys === []) {
            $keys = ['all'];
        }

        $tagFilters = SegmentCatalog::normalizeTagFilters($data['tag_filters'] ?? []);

        $frozen = isset($data['local_audience_id'])
            ? LocalAudience::query()->find((int) $data['local_audience_id'])
            : null;

        if ($frozen?->isFrozen() && MessageAudience::sameRules($frozen->keys(), $keys, $frozen->tags(), $tagFilters)) {
            $fromFrozen = static::queryFromFrozenAudience($frozen);
            if ($fromFrozen !== null) {
                return $fromFrozen;
            }
        }

        if (OneSignalSegmentCatalog::hasOneSignalKeys($keys)) {
            return AppUser::query()->whereRaw('1 = 0');
        }

        return SegmentCatalog::queryIntersection($keys, $tagFilters);
    }

    private static function queryFromFrozenAudience(LocalAudience $audience): ?Builder
    {
        if ($audience->refreshesFromOneSignal() && SupabaseAudiences::membersTableReady()) {
            $uids = $audience->members()->pluck('firebase_uid')->filter()->values()->all();
            if ($uids === []) {
                return AppUser::query()->whereRaw('1 = 0');
            }

            return AppUser::query()->whereIn('user_id', $uids);
        }

        $ids = $audience->legacyMemberIdsForSend();
        if ($ids === null) {
            return null;
        }

        if ($ids === []) {
            return AppUser::query()->whereRaw('1 = 0');
        }

        return AppUser::query()->whereIn('id', $ids);
    }
}
