<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Dropdown options + builder for OneSignal Create Segment filters.
 * Mixes DB-backed tag/field shortcuts with native OneSignal parameters.
 */
class OneSignalSegmentParameters
{
    /**
     * Built-in parameters only. No app_users scan — safe to call on every composer request.
     *
     * @return list<array{
     *   id: string,
     *   label: string,
     *   group: string,
     *   field: string,
     *   key: ?string,
     *   relations: list<string>,
     *   value_mode: string,
     *   hint: string,
     *   sample_values: list<string>
     * }>
     */
    public static function builtinOptions(): array
    {
        $options = static::coreOptions();
        $options[] = static::customTagOption();

        return $options;
    }

    public static function options(): array
    {
        $options = static::coreOptions();
        $options[static::favouriteThemeIndex()]['sample_values'] = AppUserAudience::themes()->take(12)->values()->all();

        $known = [];
        foreach ($options as $option) {
            $known[$option['id']] = true;
        }

        $samples = SegmentCatalog::tagKeySamples(8);
        foreach ($samples as $tagKey => $values) {
            $id = 'db:tag:'.$tagKey;
            if (isset($known[$id]) || in_array($tagKey, ['platform', 'favourite_theme', 'subscription_status'], true)) {
                continue;
            }

            $options[] = static::tagOption((string) $tagKey, array_slice((array) $values, 0, 8));
        }

        $options[] = static::customTagOption();

        return $options;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function coreOptions(): array
    {
        return [
            [
                'id' => 'os:country',
                'label' => 'Country',
                'group' => 'OneSignal',
                'field' => 'country',
                'key' => null,
                'relations' => ['=', '!='],
                'value_mode' => 'text',
                'hint' => 'ISO country code, e.g. GB, US',
                'sample_values' => ['GB', 'US', 'AU', 'CA', 'DE', 'FR'],
            ],
            [
                'id' => 'os:language',
                'label' => 'Language',
                'group' => 'OneSignal',
                'field' => 'language',
                'key' => null,
                'relations' => ['=', '!='],
                'value_mode' => 'text',
                'hint' => 'Language code, e.g. en',
                'sample_values' => ['en', 'es', 'fr', 'de'],
            ],
            [
                'id' => 'os:app_version',
                'label' => 'App version',
                'group' => 'OneSignal',
                'field' => 'app_version',
                'key' => null,
                'relations' => ['=', '!=', '>', '<'],
                'value_mode' => 'text',
                'hint' => 'App version string',
                'sample_values' => [],
            ],
            [
                'id' => 'os:session_count',
                'label' => 'Session count',
                'group' => 'OneSignal',
                'field' => 'session_count',
                'key' => null,
                'relations' => ['>', '<', '=', '!='],
                'value_mode' => 'number',
                'hint' => 'Number of sessions',
                'sample_values' => ['1', '5', '10'],
            ],
            [
                'id' => 'os:session_time',
                'label' => 'Session time (seconds)',
                'group' => 'OneSignal',
                'field' => 'session_time',
                'key' => null,
                'relations' => ['>', '<'],
                'value_mode' => 'number',
                'hint' => 'Total session time in seconds',
                'sample_values' => ['60', '300', '3600'],
            ],
            [
                'id' => 'os:last_session',
                'label' => 'Last session',
                'group' => 'OneSignal',
                'field' => 'last_session',
                'key' => null,
                'relations' => ['>', '<'],
                'value_mode' => 'hours',
                'hint' => 'Hours ago since last open',
                'sample_values' => ['24', '168', '720'],
            ],
            [
                'id' => 'os:first_session',
                'label' => 'First session',
                'group' => 'OneSignal',
                'field' => 'first_session',
                'key' => null,
                'relations' => ['>', '<'],
                'value_mode' => 'hours',
                'hint' => 'Hours ago since first open',
                'sample_values' => ['24', '168', '720'],
            ],
            [
                'id' => 'db:field:platform',
                'label' => 'Platform (tag)',
                'group' => 'Database',
                'field' => 'tag',
                'key' => 'platform',
                'relations' => ['=', '!=', 'exists', 'not_exists'],
                'value_mode' => 'text',
                'hint' => 'Synced platform tag — typically ios or android',
                'sample_values' => ['ios', 'android'],
            ],
            [
                'id' => 'db:field:favourite_theme',
                'label' => 'Favourite theme (tag)',
                'group' => 'Database',
                'field' => 'tag',
                'key' => 'favourite_theme',
                'relations' => ['=', '!=', 'exists', 'not_exists'],
                'value_mode' => 'text',
                'hint' => 'Matches favourite_theme on app users when tagged in OneSignal',
                'sample_values' => [],
            ],
            [
                'id' => 'db:field:subscription_status',
                'label' => 'Subscription status (tag)',
                'group' => 'Database',
                'field' => 'tag',
                'key' => 'subscription_status',
                'relations' => ['=', '!=', 'exists', 'not_exists'],
                'value_mode' => 'text',
                'hint' => 'e.g. active, cancelled',
                'sample_values' => ['active', 'cancelled', 'canceled', 'expired'],
            ],
        ];
    }

    private static function favouriteThemeIndex(): int
    {
        foreach (static::coreOptions() as $index => $option) {
            if ($option['id'] === 'db:field:favourite_theme') {
                return $index;
            }
        }

        return 0;
    }

    /**
     * @param  list<string>  $samples
     * @return array<string, mixed>
     */
    private static function tagOption(string $tagKey, array $samples): array
    {
        return [
            'id' => 'db:tag:'.$tagKey,
            'label' => $tagKey,
            'group' => 'Database tags',
            'field' => 'tag',
            'key' => $tagKey,
            'relations' => ['=', '!=', '>', '<', 'exists', 'not_exists', 'in_array', 'not_in_array'],
            'value_mode' => 'text',
            'hint' => 'OneSignal tag from app_users.tags',
            'sample_values' => $samples,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function customTagOption(): array
    {
        return [
            'id' => 'db:tag:custom',
            'label' => 'Custom tag…',
            'group' => 'Database tags',
            'field' => 'tag',
            'key' => null,
            'relations' => ['=', '!=', '>', '<', 'exists', 'not_exists', 'in_array', 'not_in_array'],
            'value_mode' => 'text',
            'hint' => 'Enter any OneSignal tag key',
            'sample_values' => [],
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupedOptions(): array
    {
        $grouped = [];
        foreach (static::options() as $option) {
            $grouped[$option['group']][] = $option;
        }

        return $grouped;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $id): ?array
    {
        foreach (static::builtinOptions() as $option) {
            if ($option['id'] === $id) {
                return $option;
            }
        }

        if (str_starts_with($id, 'db:tag:') && $id !== 'db:tag:custom') {
            $tagKey = substr($id, strlen('db:tag:'));
            if ($tagKey !== '') {
                return static::tagOption($tagKey, []);
            }
        }

        return null;
    }

    /**
     * Human-readable line for a composer / form filter row.
     *
     * @param  array<string, mixed>  $row
     */
    public static function summarizeRow(array $row): string
    {
        $option = static::find((string) ($row['parameter'] ?? ''));
        $label = $option['label'] ?? (string) ($row['parameter'] ?? 'Filter');
        if (($row['parameter'] ?? '') === 'db:tag:custom' && filled($row['tag_key'] ?? null)) {
            $label = 'Tag '.$row['tag_key'];
        }

        $relation = (string) ($row['relation'] ?? '=');
        if (in_array($relation, ['exists', 'not_exists'], true)) {
            return $label.' '.$relation;
        }

        $value = trim((string) ($row['value'] ?? ''));
        if (in_array($row['parameter'] ?? '', ['os:first_session', 'os:last_session'], true) && $value !== '') {
            $value .= ' hours ago';
        }

        return trim($label.' '.$relation.' '.$value);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function buildFilters(array $rows): array
    {
        $byId = [];
        foreach (static::options() as $option) {
            $byId[$option['id']] = $option;
        }

        $filters = [];
        $addedFilter = false;

        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $paramId = trim((string) ($row['parameter'] ?? ''));
            if ($paramId === '') {
                continue;
            }

            $option = $byId[$paramId] ?? null;
            if (! $option) {
                throw ValidationException::withMessages([
                    "filters.{$index}.parameter" => 'Unknown parameter selected.',
                ]);
            }

            $relation = trim((string) ($row['relation'] ?? '='));
            if (! in_array($relation, $option['relations'], true)) {
                throw ValidationException::withMessages([
                    "filters.{$index}.relation" => 'Invalid relation for '.$option['label'].'.',
                ]);
            }

            $needsValue = ! in_array($relation, ['exists', 'not_exists'], true);
            $value = trim((string) ($row['value'] ?? ''));
            if ($needsValue && $value === '') {
                throw ValidationException::withMessages([
                    "filters.{$index}.value" => 'A value is required for '.$option['label'].'.',
                ]);
            }

            $tagKey = $option['key'];
            if ($option['id'] === 'db:tag:custom') {
                $tagKey = trim((string) ($row['tag_key'] ?? ''));
                if ($tagKey === '') {
                    throw ValidationException::withMessages([
                        "filters.{$index}.tag_key" => 'Enter a tag key for Custom tag.',
                    ]);
                }
            }

            if ($addedFilter) {
                $join = strtoupper(trim((string) ($row['operator'] ?? 'AND')));
                if (! in_array($join, ['AND', 'OR'], true)) {
                    $join = 'AND';
                }
                $filters[] = ['operator' => $join];
            }

            $entry = [
                'field' => $option['field'],
                'relation' => $relation,
            ];

            if ($option['field'] === 'tag') {
                $entry['key'] = $tagKey;
            }

            if (in_array($option['field'], ['last_session', 'first_session'], true)) {
                $entry['hours_ago'] = $value;
            } elseif ($needsValue) {
                $entry['value'] = $value;
            }

            $filters[] = $entry;
            $addedFilter = true;
        }

        if (! $addedFilter) {
            throw ValidationException::withMessages([
                'filters' => 'Add at least one filter (database tag or OneSignal parameter).',
            ]);
        }

        return $filters;
    }
}
