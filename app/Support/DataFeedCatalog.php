<?php

namespace App\Support;

class DataFeedCatalog
{
    /**
     * @return list<array{
     *   alias: string,
     *   name: string,
     *   method: string,
     *   url: string|null,
     *   body: array<string, string>|null,
     *   fields: list<array{key: string, label: string, liquid: string}>,
     *   notes: string|null
     * }>
     */
    public static function all(): array
    {
        $feeds = config('onesignal.data_feeds', []);

        $out = [];
        foreach ($feeds as $feed) {
            if (! is_array($feed) || empty($feed['alias'])) {
                continue;
            }

            $alias = (string) $feed['alias'];
            $fields = [];
            foreach ($feed['fields'] ?? [] as $field) {
                if (is_string($field)) {
                    $key = $field;
                    $label = $field;
                } elseif (is_array($field) && ! empty($field['key'])) {
                    $key = (string) $field['key'];
                    $label = (string) ($field['label'] ?? $key);
                } else {
                    continue;
                }

                $fields[] = [
                    'key' => $key,
                    'label' => $label,
                    'liquid' => '{{ data_feed.'.$alias.'.'.$key.' }}',
                ];
            }

            $out[] = [
                'alias' => $alias,
                'name' => (string) ($feed['name'] ?? $alias),
                'method' => strtoupper((string) ($feed['method'] ?? 'POST')),
                'url' => $feed['url'] ?? null,
                'body' => is_array($feed['body'] ?? null) ? $feed['body'] : null,
                'fields' => $fields,
                'root_liquid' => '{{ data_feed.'.$alias.' }}',
                'notes' => $feed['notes'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Fast tokens that do not require scanning app_users tags.
     *
     * @return list<array{key: string, label: string, liquid: string, group: string}>
     */
    public static function basePropertyTokens(): array
    {
        return [
            ['key' => 'name', 'label' => 'Name', 'liquid' => '{{ name }}', 'group' => 'Shorthand'],
            ['key' => 'credits', 'label' => 'Credits', 'liquid' => '{{ credits }}', 'group' => 'Shorthand'],
            ['key' => 'plan', 'label' => 'Plan', 'liquid' => '{{ plan }}', 'group' => 'Shorthand'],
            ['key' => 'first_name', 'label' => 'First name', 'liquid' => '{{ first_name }}', 'group' => 'Shorthand'],
            ['key' => 'subscription.external_id', 'label' => 'External ID', 'liquid' => '{{ subscription.external_id }}', 'group' => 'Subscription'],
            ['key' => 'subscription.email', 'label' => 'Email', 'liquid' => '{{ subscription.email }}', 'group' => 'Subscription'],
        ];
    }

    /**
     * Common OneSignal Liquid tokens (tags / subscription) always available.
     *
     * @return list<array{key: string, label: string, liquid: string, group: string}>
     */
    public static function propertyTokens(bool $includeTagKeys = true): array
    {
        $tokens = static::basePropertyTokens();

        if (! $includeTagKeys) {
            return $tokens;
        }

        foreach (SegmentCatalog::tagKeys() as $tagKey) {
            $tokens[] = [
                'key' => 'tag.'.$tagKey,
                'label' => $tagKey,
                'liquid' => '{{ tag.'.$tagKey.' | default: \'\' }}',
                'group' => 'Tags',
            ];
        }

        return $tokens;
    }

    /**
     * Detect which configured feed aliases are referenced in message copy.
     *
     * @return list<string>
     */
    public static function aliasesReferencedIn(string ...$parts): array
    {
        $haystack = implode("\n", $parts);
        $found = [];

        foreach (static::all() as $feed) {
            $alias = $feed['alias'];
            if (preg_match('/\{\{\s*data_feed\.'.preg_quote($alias, '/').'[\.\s\|\}]/', $haystack)) {
                $found[] = $alias;
            }
        }

        return $found;
    }
}
