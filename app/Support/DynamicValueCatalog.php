<?php

namespace App\Support;

use App\Models\DynamicValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DynamicValueCatalog
{
    /**
     * Default mappings seeded on first visit / migrate.
     *
     * @return list<array{label: string, key: string, source: string, sort_order: int}>
     */
    public static function defaults(): array
    {
        return [
            ['label' => 'Name', 'key' => 'name', 'source' => 'tag.name', 'sort_order' => 10],
            ['label' => 'First name', 'key' => 'first_name', 'source' => 'user.first_name', 'sort_order' => 20],
            ['label' => 'User ID', 'key' => 'user_id', 'source' => 'user.user_id', 'sort_order' => 25],
            ['label' => 'Email', 'key' => 'email', 'source' => 'tag.bs_email', 'sort_order' => 30],
            ['label' => 'Credits', 'key' => 'credits', 'source' => 'data_feed.rewards.points', 'sort_order' => 40],
            ['label' => 'Statement period', 'key' => 'statement_period', 'source' => 'statement_period', 'sort_order' => 41],
            ['label' => 'Statement from', 'key' => 'statement_period_from', 'source' => 'statement_period_from', 'sort_order' => 41],
            ['label' => 'Statement to', 'key' => 'statement_period_to', 'source' => 'statement_period_to', 'sort_order' => 41],
            ['label' => 'Voucher progress', 'key' => 'voucher_progress', 'source' => 'voucher_progress', 'sort_order' => 42],
            ['label' => 'Credit activity', 'key' => 'credit_activity', 'source' => 'credit_activity', 'sort_order' => 44],
            ['label' => 'Currency', 'key' => 'currency', 'source' => 'currency', 'sort_order' => 43],
            ['label' => 'Plan', 'key' => 'plan', 'source' => 'plan', 'sort_order' => 50],
            ['label' => 'Plan period', 'key' => 'plan_period', 'source' => 'plan_period', 'sort_order' => 51],
            ['label' => 'Credits per month', 'key' => 'credits_per_month', 'source' => 'credits_per_month', 'sort_order' => 52],
            ['label' => 'Plan started', 'key' => 'plan_started', 'source' => 'plan_started', 'sort_order' => 53],
            ['label' => 'Plan expires', 'key' => 'plan_expires', 'source' => 'plan_expires', 'sort_order' => 54],
            ['label' => 'Auto-renew', 'key' => 'plan_autorenew', 'source' => 'plan_autorenew', 'sort_order' => 56],
            ['label' => 'Subscription status', 'key' => 'subscription_status', 'source' => 'tag.subscription_status', 'sort_order' => 55],
            ['label' => 'Locale', 'key' => 'locale', 'source' => 'tag.locale', 'sort_order' => 60],
            ['label' => 'External ID', 'key' => 'external_id', 'source' => 'subscription.external_id', 'sort_order' => 70],
            ['label' => 'Theme', 'key' => 'theme', 'source' => 'user.favourite_theme', 'sort_order' => 80],
            ['label' => 'Platform', 'key' => 'platform', 'source' => 'user.platform', 'sort_order' => 90],
        ];
    }

    public static function tableReady(): bool
    {
        return Schema::hasTable('dynamic_values');
    }

    public static function ensureDefaults(): void
    {
        if (! static::tableReady()) {
            return;
        }

        if (DynamicValue::query()->exists()) {
            static::syncCreditsAndPlanDefaults();

            return;
        }

        foreach (static::defaults() as $row) {
            DynamicValue::query()->create([
                ...$row,
                'is_active' => true,
            ]);
        }
    }

    private static function syncCreditsAndPlanDefaults(): void
    {
        $points = DynamicValue::query()->where('key', 'points')->first();
        $credits = DynamicValue::query()->where('key', 'credits')->first();
        if ($points && ! $credits) {
            $points->update(['label' => 'Credits', 'key' => 'credits']);
        } elseif ($points && $credits) {
            $points->update(['label' => 'Credits', 'is_active' => false]);
        }

        foreach (static::defaults() as $row) {
            DynamicValue::query()->firstOrCreate(
                ['key' => $row['key']],
                [...$row, 'is_active' => true],
            );
        }
    }

    /**
     * @return Collection<int, DynamicValue>
     */
    public static function active(): Collection
    {
        if (! static::tableReady()) {
            return collect();
        }

        static::ensureDefaults();

        return DynamicValue::query()->active()->ordered()->get();
    }

    /**
     * @return Collection<int, DynamicValue>
     */
    public static function allOrdered(): Collection
    {
        if (! static::tableReady()) {
            return collect();
        }

        static::ensureDefaults();

        return DynamicValue::query()->ordered()->get();
    }

    /**
     * Normalize source input like "tag=name" or "tag.name" → "tag.name".
     */
    public static function normalizeSource(string $source): string
    {
        $source = trim($source);
        $source = preg_replace('/\s+/', '', $source) ?? $source;

        if (preg_match('/^(tag|tags|data_feed|subscription|user)=(.+)$/i', $source, $m)) {
            return strtolower($m[1]) === 'tags'
                ? 'tag.'.$m[2]
                : strtolower($m[1]).'.'.$m[2];
        }

        // data_feed.rewards=points → data_feed.rewards.points
        if (preg_match('/^(data_feed\.[a-z0-9_]+)=([a-z0-9_]+)$/i', $source, $m)) {
            return $m[1].'.'.$m[2];
        }

        return $source;
    }

    /**
     * Normalize shortcut key: letters, numbers, underscore.
     */
    public static function normalizeKey(string $key): string
    {
        $key = strtolower(trim($key));
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? $key;

        return trim($key, '_');
    }

    /**
     * Expand {{ key }} aliases to {{ source }} for OneSignal payloads.
     *
     * @param  Collection<int, DynamicValue>|null  $definitions
     */
    public static function expandAliases(string $template, ?Collection $definitions = null): string
    {
        $definitions ??= static::active();
        if ($definitions->isEmpty() || $template === '') {
            return $template;
        }

        $map = [];
        foreach ($definitions as $def) {
            $map[$def->key] = $def->source;
        }

        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)(\s*\|[^}]*)?\s*\}\}/',
            function (array $m) use ($map) {
                $path = $m[1];
                $filters = $m[2] ?? '';
                if (isset($map[$path])) {
                    return '{{ '.$map[$path].$filters.' }}';
                }

                return $m[0];
            },
            $template
        ) ?? $template;
    }

    /**
     * Suggested source options for the setup UI.
     *
     * @return list<array{value: string, label: string, group: string}>
     */
    public static function sourceSuggestions(): array
    {
        $out = [
            ['value' => 'user.name', 'label' => 'user.name (profile name)', 'group' => 'Profile'],
            ['value' => 'user.first_name', 'label' => 'user.first_name', 'group' => 'Profile'],
            ['value' => 'user.platform', 'label' => 'user.platform', 'group' => 'Profile'],
            ['value' => 'user.favourite_theme', 'label' => 'user.favourite_theme', 'group' => 'Profile'],
            ['value' => 'user.user_id', 'label' => 'user.user_id', 'group' => 'Profile'],
            ['value' => 'subscription.external_id', 'label' => 'subscription.external_id', 'group' => 'Subscription'],
            ['value' => 'subscription.email', 'label' => 'subscription.email', 'group' => 'Subscription'],
        ];

        try {
            foreach (SegmentCatalog::tagKeys() as $tagKey) {
                $out[] = [
                    'value' => 'tag.'.$tagKey,
                    'label' => 'tag.'.$tagKey,
                    'group' => 'Tags',
                ];
            }
        } catch (\Throwable) {
            // Tags column / cache may be unavailable; page should still load.
        }

        try {
            foreach (DataFeedCatalog::all() as $feed) {
                foreach ($feed['fields'] as $field) {
                    $value = 'data_feed.'.$feed['alias'].'.'.$field['key'];
                    $out[] = [
                        'value' => $value,
                        'label' => $value,
                        'group' => 'Data feed: '.$feed['name'],
                    ];
                }
            }
        } catch (\Throwable) {
            // Optional suggestions only.
        }

        return $out;
    }
}
