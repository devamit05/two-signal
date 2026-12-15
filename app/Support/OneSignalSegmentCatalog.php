<?php

namespace App\Support;

use App\Services\OneSignalService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class OneSignalSegmentCatalog
{
    public const KEY_PREFIX = 'onesignal:';

    private const CACHE_KEY = 'onesignal_segments.list';

    private const CACHE_TTL_SECONDS = 300;

    /**
     * @return list<array{
     *   key: string,
     *   id: string,
     *   name: string,
     *   label: string,
     *   description: string,
     *   group: string,
     *   is_active: bool,
     *   read_only: bool,
     *   created_at: ?string,
     *   updated_at: ?string
     * }>
     */
    public static function all(?OneSignalService $oneSignal = null): array
    {
        $oneSignal ??= app(OneSignalService::class);

        if (! $oneSignal->isConfigured()) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () use ($oneSignal) {
            $payload = $oneSignal->viewSegments();
            $rows = is_array($payload['segments'] ?? null) ? $payload['segments'] : [];

            $out = [];
            foreach ($rows as $row) {
                if (! is_array($row) || empty($row['id']) || empty($row['name'])) {
                    continue;
                }

                $name = trim((string) $row['name']);
                $id = (string) $row['id'];
                $description = trim((string) ($row['description'] ?? ''));

                $out[] = [
                    'key' => self::keyForId($id),
                    'id' => $id,
                    'name' => $name,
                    'label' => $name,
                    'description' => $description !== '' ? $description : 'OneSignal segment',
                    'group' => self::inferGroup($name),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'read_only' => (bool) ($row['read_only'] ?? false),
                    'created_at' => isset($row['created_at']) ? (string) $row['created_at'] : null,
                    'updated_at' => isset($row['updated_at']) ? (string) $row['updated_at'] : null,
                ];
            }

            usort($out, function (array $a, array $b) {
                $groupCmp = strcmp($a['group'], $b['group']);
                if ($groupCmp !== 0) {
                    return $groupCmp;
                }

                return strcasecmp($a['name'], $b['name']);
            });

            return $out;
        });
    }

    /**
     * Preferred display order (OneSignal-style: regions & platforms first).
     *
     * @var list<string>
     */
    private const GROUP_ORDER = ['Region', 'Platform', 'Engagement', 'Subscription', 'Custom'];

    /**
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    public static function grouped(?OneSignalService $oneSignal = null): Collection
    {
        $grouped = collect(static::all($oneSignal))->groupBy('group');

        return $grouped->sortBy(function ($items, $group) {
            $idx = array_search($group, self::GROUP_ORDER, true);

            return $idx === false ? 100 + strlen($group) : $idx;
        });
    }

    /**
     * @return list<string>
     */
    public static function keys(?OneSignalService $oneSignal = null): array
    {
        return array_column(static::all($oneSignal), 'key');
    }

    public static function find(string $key, ?OneSignalService $oneSignal = null): ?array
    {
        if (! self::isOneSignalKey($key)) {
            return null;
        }

        foreach (static::all($oneSignal) as $segment) {
            if ($segment['key'] === $key || self::KEY_PREFIX.$segment['name'] === $key) {
                return $segment;
            }
        }

        // Allow compose links that use the human name: onesignal:UK
        $suffix = substr($key, strlen(self::KEY_PREFIX));
        foreach (static::all($oneSignal) as $segment) {
            if (strcasecmp($segment['name'], $suffix) === 0 || strcasecmp($segment['id'], $suffix) === 0) {
                return $segment;
            }
        }

        return static::findByName($suffix, $oneSignal);
    }

    /**
     * Match an existing OneSignal segment by display name (aliases allowed).
     *
     * @return array<string, mixed>|null
     */
    public static function findByName(string $name, ?OneSignalService $oneSignal = null): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $normalized = self::normalizeName($name);

        foreach (static::all($oneSignal) as $segment) {
            if (strcasecmp($segment['name'], $name) === 0) {
                return $segment;
            }
            if (self::normalizeName($segment['name']) === $normalized) {
                return $segment;
            }
        }

        return null;
    }

    public static function normalizeName(string $name): string
    {
        $normalized = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
        $normalized = trim(preg_replace('/\busers?\b/', '', $normalized) ?? $normalized);
        $normalized = trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);

        return match ($normalized) {
            'iphone', 'ipad' => 'ios',
            'united kingdom', 'great britain', 'britain', 'england', 'gb' => 'uk',
            'united states', 'united states of america', 'america', 'us' => 'usa',
            default => $normalized,
        };
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> OneSignal segment names for included_segments
     */
    public static function namesFromKeys(array $keys, ?OneSignalService $oneSignal = null): array
    {
        $names = [];
        foreach ($keys as $key) {
            $segment = static::find((string) $key, $oneSignal);
            if ($segment) {
                $names[] = $segment['name'];
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  list<string>  $keys
     */
    public static function hasOneSignalKeys(array $keys): bool
    {
        foreach ($keys as $key) {
            if (self::isOneSignalKey((string) $key)) {
                return true;
            }
        }

        return false;
    }

    public static function isOneSignalKey(string $key): bool
    {
        return str_starts_with($key, self::KEY_PREFIX);
    }

    public static function keyForId(string $id): string
    {
        return self::KEY_PREFIX.$id;
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Segments already cached by the Segments page. Does not call OneSignal.
     *
     * @return list<array<string, mixed>>
     */
    public static function cached(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        return is_array($cached) ? $cached : [];
    }

    /**
     * Safe fetch for UI — never throws.
     *
     * @return array{segments: list<array<string, mixed>>, error: ?string}
     */
    public static function tryAll(?OneSignalService $oneSignal = null): array
    {
        try {
            return [
                'segments' => static::all($oneSignal),
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'segments' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    public static function inferGroup(string $name): string
    {
        $normalized = strtoupper(trim($name));

        if (in_array($normalized, ['UK', 'USA', 'US', 'ROW', 'EU', 'AU', 'CA', 'UNITED KINGDOM', 'UNITED STATES'], true)
            || preg_match('/\b(UK|USA|US|ROW|EU|AUSTRALIA|CANADA)\b/i', $name)) {
            return 'Region';
        }

        if (preg_match('/\b(iOS|Android|Web)\b/i', $name)
            || in_array($normalized, ['IOS', 'ANDROID', 'WEB'], true)) {
            return 'Platform';
        }

        if (preg_match('/subscri/i', $name) || preg_match('/\b(active|engaged|inactive)\b/i', $name)) {
            return 'Engagement';
        }

        if (preg_match('/\b(plus|premium|paid|trial|free)\b/i', $name)) {
            return 'Subscription';
        }

        return 'Custom';
    }
}
