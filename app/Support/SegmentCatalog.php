<?php

namespace App\Support;

use App\Models\AppUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SegmentCatalog
{
    private const CACHE_TAG_KEYS = 'segment_catalog.tag_keys';

    private const CACHE_TAG_SAMPLES = 'segment_catalog.tag_key_samples';

    private const CACHE_TTL_SECONDS = 600;

    /**
     * Fixed + theme segments (tags are chosen separately with a custom value).
     *
     * @return list<array{key: string, label: string, group: string, description: string, filters: array<string, string>}>
     */
    public static function all(): array
    {
        $segments = [
            [
                'key' => 'all',
                'label' => 'All',
                'group' => 'Reach',
                'description' => 'No extra filter — combine with other segments for targeting.',
                'filters' => [],
            ],
            [
                'key' => 'subscribers',
                'label' => 'Subscribers',
                'group' => 'Subscription',
                'description' => 'Paid / active via tags (subscription_status, plan, …) or is_subscriber',
                'filters' => ['subscriber' => 'yes'],
            ],
            [
                'key' => 'non_subscribers',
                'label' => 'Non-subscribers',
                'group' => 'Subscription',
                'description' => 'No active paid subscription tag and is_subscriber = false',
                'filters' => ['subscriber' => 'no'],
            ],
            [
                'key' => 'platform_ios',
                'label' => 'iOS',
                'group' => 'Platform',
                'description' => 'platform = ios',
                'filters' => ['platform' => 'ios'],
            ],
            [
                'key' => 'platform_android',
                'label' => 'Android',
                'group' => 'Platform',
                'description' => 'platform = android',
                'filters' => ['platform' => 'android'],
            ],
        ];

        foreach (AppUserAudience::themes() as $theme) {
            $segments[] = [
                'key' => 'theme:'.$theme,
                'label' => $theme,
                'group' => 'Theme (will be implemented to match tags set for that theme)',
                'description' => 'favourite_theme = '.$theme,
                'filters' => ['theme' => $theme],
            ];
        }

        return $segments;
    }

    /**
     * Distinct OneSignal tag keys available for audience building.
     *
     * @return list<string>
     */
    /**
     * Tag keys already cached by a previous page load. Does not scan app_users.
     *
     * @return list<string>
     */
    public static function cachedTagKeys(): array
    {
        $cached = Cache::get(self::CACHE_TAG_KEYS);

        return is_array($cached) ? array_values($cached) : [];
    }

    public static function tagKeys(): array
    {
        return Cache::remember(self::CACHE_TAG_KEYS, self::CACHE_TTL_SECONDS, function () {
            $keys = [];

            AppUser::query()
                ->whereNotNull('tags')
                ->select(['id', 'tags'])
                ->orderBy('id')
                ->chunkById(500, function ($users) use (&$keys) {
                    foreach ($users as $user) {
                        $tags = is_array($user->tags) ? $user->tags : [];
                        foreach (array_keys($tags) as $key) {
                            if ($key === '' || $key === null) {
                                continue;
                            }
                            $keys[(string) $key] = true;
                        }
                    }
                });

            $list = array_keys($keys);
            sort($list);

            return $list;
        });
    }

    /**
     * Sample values seen for a tag key (for UI hints).
     *
     * @return list<string>
     */
    public static function sampleValuesForTag(string $tagKey, int $limit = 12): array
    {
        if (Cache::has(self::CACHE_TAG_SAMPLES)) {
            /** @var array<string, list<string>> $cached */
            $cached = Cache::get(self::CACHE_TAG_SAMPLES, []);
            if (array_key_exists($tagKey, $cached)) {
                return array_slice($cached[$tagKey], 0, $limit);
            }
        }

        return static::scanSampleValuesForTag($tagKey, $limit);
    }

    /**
     * @return list<string>
     */
    private static function scanSampleValuesForTag(string $tagKey, int $limit = 12): array
    {
        $values = [];

        AppUser::query()
            ->whereNotNull('tags')
            ->select(['id', 'tags'])
            ->orderBy('id')
            ->chunkById(500, function ($users) use (&$values, $tagKey, $limit) {
                foreach ($users as $user) {
                    $tags = is_array($user->tags) ? $user->tags : [];
                    if (! array_key_exists($tagKey, $tags) || $tags[$tagKey] === null || $tags[$tagKey] === '') {
                        continue;
                    }
                    $value = is_bool($tags[$tagKey]) ? ($tags[$tagKey] ? 'true' : 'false') : (string) $tags[$tagKey];
                    $values[$value] = true;
                    if (count($values) >= $limit) {
                        return false;
                    }
                }
            });

        $list = array_keys($values);
        sort($list);

        return $list;
    }

    /**
     * Sample values for every tag key in a single table pass (cached).
     *
     * @return array<string, list<string>>
     */
    public static function tagKeySamples(int $perKey = 12): array
    {
        return Cache::remember(self::CACHE_TAG_SAMPLES, self::CACHE_TTL_SECONDS, function () use ($perKey) {
            /** @var array<string, array<string, true>> $sets */
            $sets = [];

            AppUser::query()
                ->whereNotNull('tags')
                ->select(['id', 'tags'])
                ->orderBy('id')
                ->chunkById(500, function ($users) use (&$sets, $perKey) {
                    foreach ($users as $user) {
                        $tags = is_array($user->tags) ? $user->tags : [];
                        foreach ($tags as $key => $raw) {
                            if ($key === '' || $key === null || $raw === null || $raw === '') {
                                continue;
                            }
                            $key = (string) $key;
                            if (! isset($sets[$key])) {
                                $sets[$key] = [];
                            }
                            if (count($sets[$key]) >= $perKey) {
                                continue;
                            }
                            $value = is_bool($raw) ? ($raw ? 'true' : 'false') : (string) $raw;
                            $sets[$key][$value] = true;
                        }
                    }
                });

            $out = [];
            foreach ($sets as $key => $values) {
                $list = array_keys($values);
                sort($list);
                $out[$key] = $list;
            }
            ksort($out);

            return $out;
        });
    }

    public static function flushTagCache(): void
    {
        Cache::forget(self::CACHE_TAG_KEYS);
        Cache::forget(self::CACHE_TAG_SAMPLES);
    }

    /**
     * Normalize tag filters from request: [{key, value}, ...] with both present.
     *
     * @return list<array{key: string, value: string}>
     */
    public static function normalizeTagFilters(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($key === '' || $value === '') {
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
                continue;
            }
            $out[] = ['key' => $key, 'value' => $value];
        }

        // Dedupe identical key=value
        $seen = [];
        $unique = [];
        foreach ($out as $row) {
            $id = $row['key'].'='.$row['value'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $unique[] = $row;
        }

        return $unique;
    }

    public static function grouped(): Collection
    {
        return collect(static::all())->groupBy('group');
    }

    /**
     * @param  list<string>  $selectedKeys
     */
    public static function groupedForSelection(array $selectedKeys): Collection
    {
        $grouped = static::grouped();
        $activity = static::selectedTimeWindows($selectedKeys);
        if ($activity !== []) {
            $grouped = $grouped->put('Activity', collect($activity));
        }

        return $grouped;
    }

    public static function find(string $key): ?array
    {
        foreach (static::all() as $segment) {
            if ($segment['key'] === $key) {
                return $segment;
            }
        }

        return static::timeWindowSegment($key);
    }

    /**
     * Encode a first_seen / last_seen window as a local segment key.
     * Relation "<" means "within the last N hours"; ">" means "more than N hours ago".
     */
    public static function timeWindowKey(string $field, string $relation, int $hours): string
    {
        $hours = max(1, min(87600, $hours));
        $relation = $relation === '>' ? '>' : '<';
        $field = $field === 'last_seen' ? 'last_seen' : 'first_seen';

        return $field.':'.$relation.$hours;
    }

    /**
     * @return array{key: string, label: string, group: string, description: string, filters: array<string, string>}|null
     */
    public static function timeWindowSegment(string $key): ?array
    {
        if (! preg_match('/^(first_seen|last_seen):([<>])(\d{1,5})$/', $key, $match)) {
            return null;
        }

        $field = $match[1];
        $relation = $match[2];
        $hours = (int) $match[3];
        if ($hours < 1) {
            return null;
        }

        $span = static::hoursLabel($hours);
        $joined = $field === 'first_seen';
        $label = match (true) {
            $joined && $relation === '<' => 'Joined last '.$span,
            $joined && $relation === '>' => 'First seen over '.$span.' ago',
            ! $joined && $relation === '<' => 'Active in last '.$span,
            default => 'Inactive for '.$span,
        };

        return [
            'key' => $key,
            'label' => $label,
            'group' => 'Activity',
            'description' => $field.' '.$relation.' '.$hours.' hours',
            'filters' => [
                'seen_field' => $field,
                'seen_relation' => $relation,
                'seen_hours' => (string) $hours,
            ],
        ];
    }

    /**
     * @param  list<string>  $segmentKeys
     * @return list<array{key: string, label: string, group: string, description: string, filters: array<string, string>}>
     */
    public static function selectedTimeWindows(array $segmentKeys): array
    {
        $out = [];
        foreach (array_values(array_unique(array_filter($segmentKeys))) as $key) {
            $segment = static::timeWindowSegment((string) $key);
            if ($segment) {
                $out[] = $segment;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(static::all(), 'key');
    }

    public static function applySegmentFilters(Builder $query, array $segment): Builder
    {
        $filters = $segment['filters'] ?? [];

        if (($filters['subscriber'] ?? '') === 'yes') {
            $query->subscribers();
        }
        if (($filters['subscriber'] ?? '') === 'no') {
            $query->nonSubscribers();
        }
        if (in_array($filters['platform'] ?? '', ['ios', 'android'], true)) {
            $query->platform($filters['platform']);
        }
        if (($filters['theme'] ?? '') !== '') {
            $query->where('favourite_theme', $filters['theme']);
        }

        $field = (string) ($filters['seen_field'] ?? '');
        $relation = (string) ($filters['seen_relation'] ?? '');
        $hours = (int) ($filters['seen_hours'] ?? 0);
        if (in_array($field, ['first_seen', 'last_seen'], true) && in_array($relation, ['<', '>'], true) && $hours > 0) {
            $cutoff = now()->subHours($hours);
            $query->whereNotNull($field);
            if ($relation === '<') {
                $query->where($field, '>=', $cutoff);
            } else {
                $query->where($field, '<', $cutoff);
            }
        }

        return $query;
    }

    /**
     * Group resolved segments by their UI group (Platform, Subscription, …).
     *
     * @param  list<string>  $segmentKeys
     * @return array<string, list<array{key: string, label: string, group: string, description: string, filters: array<string, string>}>>
     */
    public static function groupSelectedSegments(array $segmentKeys): array
    {
        $grouped = [];

        foreach (array_values(array_unique(array_filter($segmentKeys))) as $key) {
            if ($key === 'all') {
                continue;
            }
            $segment = static::find($key);
            if (! $segment) {
                continue;
            }
            $grouped[$segment['group']][] = $segment;
        }

        return $grouped;
    }

    public static function applyTagFilter(Builder $query, string $key, string $value): Builder
    {
        $driver = DB::connection()->getDriverName();
        $jsonPath = '$."'.str_replace('"', '', $key).'"';

        if ($driver === 'sqlite') {
            $query->whereRaw('json_extract(tags, ?) = ?', [$jsonPath, $value]);
        } elseif ($driver === 'pgsql') {
            $query->whereRaw('tags->>? = ?', [$key, $value]);
        } else {
            $query->where("tags->{$key}", $value);
        }

        return $query;
    }

    /**
     * Match OneSignal-style audience filters:
     * - All / no specific chips → everyone (like an empty filter set)
     * - Within a group (Platform, Theme, …) → OR ("is any of")
     * - Across groups → AND (default between filter rows)
     * - Tag filters → AND
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public static function queryIntersection(array $segmentKeys, array $tagFilters = [], bool $requireOneSignalId = true): Builder
    {
        $keys = array_values(array_unique(array_filter($segmentKeys)));
        $query = AppUser::query();
        if ($requireOneSignalId) {
            $query->whereNotNull('onesignal_id')
                ->where('onesignal_id', '!=', '');
        }

        $unknown = array_filter(
            $keys,
            fn (string $key) => $key !== 'all' && static::find($key) === null
        );
        if ($unknown !== []) {
            return $query->whereRaw('1 = 0');
        }

        $grouped = static::groupSelectedSegments($keys);

        // No specific filters → All (everyone with a OneSignal id).
        foreach ($grouped as $segments) {
            if (count($segments) === 1) {
                static::applySegmentFilters($query, $segments[0]);

                continue;
            }

            // Same group = "is any of" (OR), matching OneSignal multi-value filters.
            $query->where(function (Builder $groupQuery) use ($segments) {
                foreach ($segments as $index => $segment) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $groupQuery->{$method}(function (Builder $inner) use ($segment) {
                        static::applySegmentFilters($inner, $segment);
                    });
                }
            });
        }

        foreach ($tagFilters as $tag) {
            static::applyTagFilter($query, $tag['key'], $tag['value']);
        }

        return $query;
    }

    /**
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     * @return list<string>
     */
    public static function resolveIntersectionOneSignalIds(array $segmentKeys, array $tagFilters = []): array
    {
        return static::queryIntersection($segmentKeys, $tagFilters)
            ->pluck('onesignal_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $segmentKeys
     * @return list<array{key: string, label: string, group: string, description: string, filters: array<string, string>}>
     */
    public static function resolveSegments(array $segmentKeys): array
    {
        $out = [];
        foreach (array_unique($segmentKeys) as $key) {
            $segment = static::find($key);
            if ($segment) {
                $out[] = $segment;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public static function audienceLabel(array $segmentKeys, array $tagFilters = []): string
    {
        $parts = [];

        foreach (static::groupSelectedSegments($segmentKeys) as $group => $segments) {
            $names = array_map(fn (array $s) => $s['label'], $segments);
            // Shorten long theme group title for the summary line.
            $groupLabel = str_starts_with($group, 'Theme') ? 'Theme' : $group;
            $parts[] = $groupLabel.': '.implode(' or ', $names);
        }

        if ($parts === []) {
            $parts[] = 'All';
        }

        foreach ($tagFilters as $tag) {
            $parts[] = 'Tag: '.$tag['key'].'='.$tag['value'];
        }

        return implode(' and ', $parts);
    }

    /**
     * Synthetic segment entries for payload metadata (includes custom tags).
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function resolveAudienceParts(array $segmentKeys, array $tagFilters = []): array
    {
        $parts = static::resolveSegments($segmentKeys);

        foreach ($tagFilters as $tag) {
            $parts[] = [
                'key' => 'tag:'.$tag['key'].'='.$tag['value'],
                'label' => $tag['key'].' = '.$tag['value'],
                'group' => 'OneSignal tags',
                'description' => '',
                'filters' => [],
            ];
        }

        return $parts;
    }

    /**
     * @return list<array{key: string, label: string, group: string, description: string, filters: array<string, string>, users: int, with_onesignal: int}>
     */
    public static function withCounts(): array
    {
        return array_map(function (array $segment) {
            $base = AppUser::query();
            static::applySegmentFilters($base, $segment);

            $users = (clone $base)->count();
            $withOnesignal = (clone $base)
                ->whereNotNull('onesignal_id')
                ->where('onesignal_id', '!=', '')
                ->count();

            return $segment + [
                'users' => $users,
                'with_onesignal' => $withOnesignal,
            ];
        }, static::all());
    }

    /**
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public static function intersectionCount(array $segmentKeys, array $tagFilters = []): int
    {
        return static::queryIntersection($segmentKeys, $tagFilters)->count();
    }

    /**
     * True when audience is only "All" with no tag filters.
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public static function isBroadcastAll(array $segmentKeys, array $tagFilters = []): bool
    {
        $keys = array_values(array_unique(array_filter($segmentKeys)));

        return ($keys === [] || $keys === ['all']) && $tagFilters === [];
    }

    private static function hoursLabel(int $hours): string
    {
        if ($hours % 24 === 0) {
            $days = intdiv($hours, 24);

            return $days === 1 ? '1 day' : $days.' days';
        }

        return $hours === 1 ? '1 hour' : $hours.' hours';
    }
}
