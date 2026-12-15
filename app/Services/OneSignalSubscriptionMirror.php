<?php

namespace App\Services;

use App\Models\OnesignalSubscription;
use App\Support\OneSignalNamedUsers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OneSignalSubscriptionMirror
{
    public const CACHE_FULL_AT = 'onesignal_mirror.full_completed_at';

    public const CACHE_INCREMENTAL_AT = 'onesignal_mirror.last_incremental_at';

    public function __construct(
        protected OneSignalService $oneSignal,
        protected OneSignalNamedUsers $namedUsers,
    ) {}

    public function isReady(): bool
    {
        if (! Schema::hasTable('onesignal_subscriptions')) {
            return false;
        }

        return OnesignalSubscription::query()->exists();
    }

    public function fullSync(): array
    {
        $path = $this->namedUsers->cachedExportPath($this->oneSignal);

        return $this->importFromExportPath($path, incremental: false);
    }

    public function incrementalSync(): array
    {
        $path = $this->namedUsers->cachedExportPath($this->oneSignal);

        return $this->importFromExportPath($path, incremental: true);
    }

    /**
     * @return array{inserted: int, updated: int, skipped: int, scanned: int}
     */
    public function importFromExportPath(string $path, bool $incremental): array
    {
        if (! Schema::hasTable('onesignal_subscriptions')) {
            throw new \RuntimeException(
                'Missing onesignal_subscriptions table. Run: php artisan migrate --force'
            );
        }

        if (! is_file($path)) {
            throw new \RuntimeException('OneSignal export file is missing.');
        }

        $header = file_get_contents($path, false, null, 0, 2);
        $isGzip = $header !== false && str_starts_with($header, "\x1f\x8b");
        $handle = $isGzip ? gzopen($path, 'rb') : fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Could not read the OneSignal export.');
        }

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $scanned = 0;
        $now = now();
        $seenInRun = [];

        if (! $incremental) {
            OnesignalSubscription::query()->delete();
        }

        try {
            $map = $this->columnMap($handle, $isGzip);
            if ($map === null) {
                return compact('inserted', 'updated', 'skipped', 'scanned');
            }

            while (($csvRow = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $scanned++;
                $parsed = $this->parseRow($csvRow, $map);
                if ($parsed === null) {
                    $skipped++;

                    continue;
                }

                $this->persistParsedRow(
                    $parsed,
                    $now,
                    $incremental,
                    $seenInRun,
                    $inserted,
                    $updated,
                    $skipped,
                );
            }
        } finally {
            $isGzip ? gzclose($handle) : fclose($handle);
        }

        if ($incremental) {
            Cache::put(self::CACHE_INCREMENTAL_AT, $now->toIso8601String(), 86400 * 30);
        } else {
            Cache::put(self::CACHE_FULL_AT, $now->toIso8601String(), 86400 * 30);
            Cache::put(self::CACHE_INCREMENTAL_AT, $now->toIso8601String(), 86400 * 30);
        }

        return compact('inserted', 'updated', 'skipped', 'scanned');
    }

    /**
     * @param  array{
     *   onesignal_player_id: string,
     *   external_user_id: ?string,
     *   tags: array<string, string>,
     *   display_name: ?string,
     *   invalid_identifier: ?bool,
     *   notification_types: ?int,
     *   device_type: ?int,
     *   subscription_created_at: ?Carbon
     * }  $parsed
     * @param  array<string, true>  $seenInRun
     */
    private function persistParsedRow(
        array $parsed,
        Carbon $now,
        bool $incremental,
        array &$seenInRun,
        int &$inserted,
        int &$updated,
        int &$skipped,
    ): void {
        $playerId = $parsed['onesignal_player_id'];
        if (isset($seenInRun[$playerId])) {
            $skipped++;

            return;
        }
        $seenInRun[$playerId] = true;

        $attributes = [
            'external_user_id' => $parsed['external_user_id'],
            'tags' => $parsed['tags'],
            'display_name' => $parsed['display_name'],
            'invalid_identifier' => $parsed['invalid_identifier'],
            'notification_types' => $parsed['notification_types'],
            'device_type' => $parsed['device_type'],
            'subscription_created_at' => $parsed['subscription_created_at'],
            'last_synced_at' => $now,
        ];

        try {
            $existing = OnesignalSubscription::query()
                ->where('onesignal_player_id', $playerId)
                ->first();

            if ($existing) {
                if ($incremental) {
                    $existing->update($attributes);
                    $updated++;
                } else {
                    $skipped++;
                }

                return;
            }

            OnesignalSubscription::query()->create(array_merge($attributes, [
                'onesignal_player_id' => $playerId,
                'first_synced_at' => $now,
            ]));
            $inserted++;
        } catch (Throwable $e) {
            if ($this->isDuplicatePlayerId($e)) {
                $skipped++;

                return;
            }

            throw $e;
        }
    }

    /**
     * @param  resource  $handle
     * @return array<string, int>|null
     */
    private function columnMap($handle, bool $isGzip): ?array
    {
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! is_array($header)) {
            return null;
        }

        $columns = [];
        foreach ($header as $index => $name) {
            $columns[strtolower(trim((string) $name))] = $index;
        }

        if (! isset($columns['tags'])) {
            return null;
        }

        return $columns;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $columns
     * @return array{
     *   onesignal_player_id: string,
     *   external_user_id: ?string,
     *   tags: array<string, string>,
     *   display_name: ?string,
     *   invalid_identifier: ?bool,
     *   notification_types: ?int,
     *   device_type: ?int,
     *   subscription_created_at: ?Carbon
     * }|null
     */
    private function parseRow(array $row, array $columns): ?array
    {
        $tagsIndex = $columns['tags'];
        $tags = $this->decodeTags((string) ($row[$tagsIndex] ?? ''));
        if ($tags === []) {
            return null;
        }

        $idIndex = $columns['id'] ?? null;
        $playerId = $idIndex !== null ? trim((string) ($row[$idIndex] ?? '')) : '';
        if ($playerId === '') {
            return null;
        }

        $externalIndex = $columns['external_user_id'] ?? ($columns['external_id'] ?? null);
        $externalId = $externalIndex !== null ? trim((string) ($row[$externalIndex] ?? '')) : '';

        return [
            'onesignal_player_id' => $playerId,
            'external_user_id' => $externalId !== '' ? $externalId : null,
            'tags' => $tags,
            'display_name' => app(OneSignalNamedUsers::class)->displayNameFromTags($tags),
            'invalid_identifier' => $this->nullableBool($row, $columns, 'invalid_identifier'),
            'notification_types' => $this->nullableInt($row, $columns, 'notification_types'),
            'device_type' => $this->nullableInt($row, $columns, 'device_type'),
            'subscription_created_at' => $this->createdAtFromRow($row, $columns),
        ];
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $columns
     */
    private function nullableBool(array $row, array $columns, string $key): ?bool
    {
        if (! isset($columns[$key])) {
            return null;
        }

        $raw = strtolower(trim((string) ($row[$columns[$key]] ?? '')));
        if ($raw === '') {
            return null;
        }
        if (in_array($raw, ['1', 'true', 't', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($raw, ['0', 'false', 'f', 'no', 'n'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $columns
     */
    private function nullableInt(array $row, array $columns, string $key): ?int
    {
        if (! isset($columns[$key])) {
            return null;
        }

        $raw = trim((string) ($row[$columns[$key]] ?? ''));
        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $columns
     */
    private function createdAtFromRow(array $row, array $columns): ?Carbon
    {
        foreach (['created_at', 'created_at_utc', 'created_at_unix'] as $key) {
            if (! isset($columns[$key])) {
                continue;
            }
            $raw = trim((string) ($row[$columns[$key]] ?? ''));
            if ($raw === '') {
                continue;
            }
            $parsed = $this->parseExportTimestamp($raw);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * OneSignal export datetimes are UTC wall times without a zone suffix.
     * Parsing in app timezone (e.g. Europe/London) breaks on DST gaps in MySQL.
     */
    private function parseExportTimestamp(string $raw): ?Carbon
    {
        if (ctype_digit($raw)) {
            $unix = (int) $raw;

            return $unix > 0 ? Carbon::createFromTimestamp($unix, 'UTC') : null;
        }

        try {
            return Carbon::parse($raw, 'UTC');
        } catch (Throwable) {
            return null;
        }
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

    private function isDuplicatePlayerId(Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'duplicate')
            || str_contains($message, 'unique')
            || str_contains($message, '1062');
    }
}
