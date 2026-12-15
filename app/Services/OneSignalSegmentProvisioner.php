<?php

namespace App\Services;

use App\Support\OneSignalSegmentCatalog;
use App\Support\OneSignalSegmentParameters;
use RuntimeException;

class OneSignalSegmentProvisioner
{
    public function __construct(private OneSignalService $oneSignal) {}

    /**
     * Find or create an OneSignal segment for each audience condition, plus a
     * combined AND segment when there is more than one (included_segments OR).
     *
     * @param  list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>  $filters
     * @return array{
     *     segment_keys: list<string>,
     *     created: list<string>,
     *     reused: list<string>,
     *     message: string
     * }
     */
    public function ensureForPush(array $filters): array
    {
        if (! $this->oneSignal->isConfigured()) {
            throw new RuntimeException('OneSignal is not configured, so missing segments cannot be created.');
        }

        if ($filters === []) {
            throw new RuntimeException('No audience filters were provided to create segments from.');
        }

        $specs = $this->specsFromFilters($filters);
        $created = [];
        $reused = [];
        $resolved = [];

        foreach ($specs as $spec) {
            $segment = $this->findOrCreate($spec['name'], $spec['filters'], $spec['description']);
            $resolved[] = $segment;
            if ($segment['created']) {
                $created[] = $segment['name'];
            } else {
                $reused[] = $segment['name'];
            }
        }

        $target = $resolved[array_key_last($resolved)];
        $parts = [];
        if ($reused !== []) {
            $parts[] = 'Reused '.self::listNames($reused).'.';
        }
        if ($created !== []) {
            $parts[] = 'Created '.self::listNames($created).'.';
        }
        $parts[] = 'Push will use “'.$target['name'].'”.';

        return [
            'segment_keys' => [$target['key']],
            'created' => $created,
            'reused' => $reused,
            'message' => implode(' ', $parts),
        ];
    }

    /**
     * @param  list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>  $filters
     * @return list<array{name: string, description: string, filters: list<array<string, string>>, combined: bool}>
     */
    public function specsFromFilters(array $filters): array
    {
        $atomics = [];
        foreach ($filters as $filter) {
            $name = $this->atomicName($filter);
            $atomics[] = [
                'name' => $name,
                'description' => OneSignalSegmentParameters::summarizeRow($filter),
                'filters' => [[
                    ...$filter,
                    'operator' => 'AND',
                ]],
                'combined' => false,
            ];
        }

        if (count($atomics) < 2) {
            return $atomics;
        }

        $combinedFilters = [];
        foreach ($filters as $index => $filter) {
            $combinedFilters[] = [
                ...$filter,
                'operator' => $index === 0 ? 'AND' : (in_array($filter['operator'] ?? 'AND', ['AND', 'OR'], true) ? $filter['operator'] : 'AND'),
            ];
        }

        $atomics[] = [
            'name' => implode(' · ', array_column($atomics, 'name')),
            'description' => implode(' and ', array_column($atomics, 'description')),
            'filters' => $combinedFilters,
            'combined' => true,
        ];

        return $atomics;
    }

    /**
     * @param  list<array<string, string>>  $filterRows
     * @return array{key: string, id: string, name: string, created: bool}
     */
    public function findOrCreate(string $name, array $filterRows, ?string $description = null): array
    {
        $existing = OneSignalSegmentCatalog::findByName($name);
        if ($existing) {
            return [
                'key' => $existing['key'],
                'id' => $existing['id'],
                'name' => $existing['name'],
                'created' => false,
            ];
        }

        $payload = OneSignalSegmentParameters::buildFilters($filterRows);
        $response = $this->oneSignal->createSegment($name, $payload, $description);
        OneSignalSegmentCatalog::flushCache();

        $id = trim((string) ($response['id'] ?? ''));
        if ($id === '') {
            $created = OneSignalSegmentCatalog::findByName($name);
            if ($created) {
                return [
                    'key' => $created['key'],
                    'id' => $created['id'],
                    'name' => $created['name'],
                    'created' => true,
                ];
            }

            throw new RuntimeException('OneSignal created the segment but did not return an id for “'.$name.'”.');
        }

        return [
            'key' => OneSignalSegmentCatalog::keyForId($id),
            'id' => $id,
            'name' => $name,
            'created' => true,
        ];
    }

    /**
     * @param  array{parameter: string, relation: string, value: string, operator?: string, tag_key?: string}  $filter
     */
    public function atomicName(array $filter): string
    {
        $parameter = (string) ($filter['parameter'] ?? '');
        $value = trim((string) ($filter['value'] ?? ''));
        $relation = (string) ($filter['relation'] ?? '=');

        if ($parameter === 'db:field:platform') {
            return $value === 'android' ? 'Android' : 'iOS';
        }

        if ($parameter === 'os:first_session' && $relation === '<' && $value !== '') {
            return 'Joined last '.$value.' hours';
        }

        if ($parameter === 'os:first_session' && $relation === '>' && $value !== '') {
            return 'First session over '.$value.' hours ago';
        }

        if ($parameter === 'os:last_session' && $relation === '>' && $value !== '') {
            return 'Inactive for '.$value.' hours';
        }

        if ($parameter === 'os:country') {
            return match (strtoupper($value)) {
                'GB' => 'UK',
                'US' => 'USA',
                default => strtoupper($value),
            };
        }

        if ($parameter === 'db:field:subscription_status') {
            return in_array(strtolower($value), ['active', 'subscriber', 'subscribers', 'paid'], true)
                ? 'Subscribers'
                : 'Non-subscribers';
        }

        $line = OneSignalSegmentParameters::summarizeRow($filter);

        return $line !== '' ? $line : 'Audience filter';
    }

    /**
     * @param  list<string>  $names
     */
    private static function listNames(array $names): string
    {
        if (count($names) === 1) {
            return '“'.$names[0].'”';
        }

        $last = array_pop($names);

        return '“'.implode('”, “', $names).'” and “'.$last.'”';
    }
}
