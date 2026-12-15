<?php

namespace App\Support;

class LocalAudienceMapper
{
    /**
     * Turn OneSignal segment keys / names into Twosignal local chips + tags.
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key?: string, value?: string}>  $tagFilters
     * @return array{segment_keys: list<string>, tag_filters: list<array{key: string, value: string}>, unmapped: list<string>}
     */
    public static function localise(array $segmentKeys, array $tagFilters = []): array
    {
        $keys = [];
        $tags = static::uniqueTags(static::sanitizeTags($tagFilters));
        $unmapped = [];

        foreach ($segmentKeys as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '' || $raw === 'all') {
                continue;
            }

            if (SegmentCatalog::find($raw) && ! OneSignalSegmentCatalog::isOneSignalKey($raw)) {
                $keys[] = $raw;

                continue;
            }

            $mapped = static::localiseName(static::displayName($raw));
            if ($mapped['segment_keys'] === [] && $mapped['tag_filters'] === []) {
                $unmapped[] = $mapped['label'] !== '' ? $mapped['label'] : $raw;

                continue;
            }

            foreach ($mapped['segment_keys'] as $key) {
                $keys[] = $key;
            }
            foreach ($mapped['tag_filters'] as $tag) {
                $tags[] = $tag;
            }
        }

        $keys = array_values(array_unique($keys));
        $tags = static::uniqueTags($tags);

        if ($keys === []) {
            $keys = ['all'];
        }

        return [
            'segment_keys' => $keys,
            'tag_filters' => $tags,
            'unmapped' => array_values(array_unique($unmapped)),
        ];
    }

    /**
     * @return array{segment_keys: list<string>, tag_filters: list<array{key: string, value: string}>, label: string}
     */
    public static function localiseName(string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['segment_keys' => [], 'tag_filters' => [], 'label' => ''];
        }

        $parts = preg_split('/\s*[·|,]\s*/', $name) ?: [$name];
        if (count($parts) > 1) {
            $keys = [];
            $tags = [];
            foreach ($parts as $part) {
                $mapped = static::localiseAtomic((string) $part);
                foreach ($mapped['segment_keys'] as $key) {
                    $keys[] = $key;
                }
                foreach ($mapped['tag_filters'] as $tag) {
                    $tags[] = $tag;
                }
            }

            return [
                'segment_keys' => array_values(array_unique($keys)),
                'tag_filters' => static::uniqueTags($tags),
                'label' => $name,
            ];
        }

        return static::localiseAtomic($name);
    }

    /**
     * @return array{segment_keys: list<string>, tag_filters: list<array{key: string, value: string}>, label: string}
     */
    protected static function localiseAtomic(string $name): array
    {
        $empty = ['segment_keys' => [], 'tag_filters' => [], 'label' => $name];
        $normalized = OneSignalSegmentCatalog::normalizeName($name);

        if (SegmentCatalog::find($name) && ! OneSignalSegmentCatalog::isOneSignalKey($name)) {
            return ['segment_keys' => [$name], 'tag_filters' => [], 'label' => $name];
        }

        $alias = match ($normalized) {
            'all', 'everyone', 'everybody', 'all users' => 'all',
            'subscribers', 'subscriber', 'paid', 'paid users', 'paying', 'premium' => 'subscribers',
            'non subscribers', 'non-subscribers', 'free' => 'non_subscribers',
            'ios', 'iphone', 'ipad' => 'platform_ios',
            'android' => 'platform_android',
            default => null,
        };

        if ($alias !== null) {
            return ['segment_keys' => [$alias], 'tag_filters' => [], 'label' => $name];
        }

        $country = match ($normalized) {
            'uk', 'gb' => 'GB',
            'usa', 'us' => 'US',
            default => null,
        };
        if ($country !== null) {
            return [
                'segment_keys' => [],
                'tag_filters' => [['key' => static::countryTagKey(), 'value' => $country]],
                'label' => $name,
            ];
        }

        if (preg_match('/joined last (\d+)\s*(hours?|hrs?|h|days?|d)\b/i', $name, $match)
            || preg_match('/first (?:seen|session) over (\d+)\s*(hours?|hrs?|h|days?|d)\b/i', $name, $match)) {
            $hours = static::toHours((int) $match[1], (string) $match[2]);
            $relation = str_contains(strtolower($name), 'over') ? '>' : '<';

            return [
                'segment_keys' => [SegmentCatalog::timeWindowKey('first_seen', $relation, $hours)],
                'tag_filters' => [],
                'label' => $name,
            ];
        }

        if (preg_match('/inactive for (\d+)\s*(hours?|hrs?|h|days?|d)\b/i', $name, $match)
            || preg_match('/active in last (\d+)\s*(hours?|hrs?|h|days?|d)\b/i', $name, $match)) {
            $hours = static::toHours((int) $match[1], (string) $match[2]);
            $relation = str_contains(strtolower($name), 'inactive') ? '>' : '<';

            return [
                'segment_keys' => [SegmentCatalog::timeWindowKey('last_seen', $relation, $hours)],
                'tag_filters' => [],
                'label' => $name,
            ];
        }

        foreach (SegmentCatalog::all() as $segment) {
            if (strcasecmp($segment['label'], $name) === 0 || strcasecmp($segment['key'], $name) === 0) {
                return ['segment_keys' => [$segment['key']], 'tag_filters' => [], 'label' => $name];
            }
        }

        return $empty;
    }

    protected static function displayName(string $key): string
    {
        if (! OneSignalSegmentCatalog::isOneSignalKey($key)) {
            return $key;
        }

        $segment = OneSignalSegmentCatalog::find($key);
        if ($segment) {
            return (string) $segment['name'];
        }

        return substr($key, strlen(OneSignalSegmentCatalog::KEY_PREFIX));
    }

    protected static function countryTagKey(): string
    {
        $index = array_flip(SegmentCatalog::tagKeys());
        foreach (['country', 'country_code', 'region', 'locale'] as $key) {
            if (isset($index[$key])) {
                return $key;
            }
        }

        return 'country';
    }

    protected static function toHours(int $amount, string $unit): int
    {
        $amount = max(1, $amount);
        if (preg_match('/^d/i', $unit)) {
            $amount *= 24;
        }

        return $amount;
    }

    /**
     * @param  list<array{key?: string, value?: string}>  $raw
     * @return list<array{key: string, value: string}>
     */
    protected static function sanitizeTags(array $raw): array
    {
        $out = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($key === '' || $value === '' || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
                continue;
            }
            $out[] = ['key' => $key, 'value' => $value];
        }

        return $out;
    }

    /**
     * @param  list<array{key: string, value: string}>  $tags
     * @return list<array{key: string, value: string}>
     */
    protected static function uniqueTags(array $tags): array
    {
        $out = [];
        $seen = [];
        foreach ($tags as $tag) {
            $id = $tag['key'].'='.$tag['value'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $tag;
        }

        return $out;
    }
}
