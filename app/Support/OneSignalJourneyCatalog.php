<?php

namespace App\Support;

use App\Services\OneSignalService;
use Illuminate\Support\Facades\Cache;
use Throwable;

class OneSignalJourneyCatalog
{
    private const CACHE_KEY = 'onesignal_journeys.list';

    private const CACHE_TTL_SECONDS = 300;

    /**
     * @return list<array{
     *   id: string,
     *   name: string,
     *   state: string,
     *   audience_kind: ?string,
     *   created_source: ?string,
     *   created_at: ?string,
     *   updated_at: ?string,
     *   started_at: ?string,
     *   archived_at: ?string,
     *   dashboard_url: string
     * }>
     */
    public static function all(?OneSignalService $oneSignal = null): array
    {
        $oneSignal ??= app(OneSignalService::class);

        if (! $oneSignal->isConfigured()) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () use ($oneSignal) {
            $out = [];
            foreach ($oneSignal->viewAllJourneys() as $row) {
                $id = trim((string) ($row['id'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));
                if ($id === '' || $name === '') {
                    continue;
                }

                $audience = is_array($row['audience'] ?? null) ? $row['audience'] : [];

                $out[] = [
                    'id' => $id,
                    'name' => $name,
                    'state' => strtolower(trim((string) ($row['state'] ?? 'draft'))) ?: 'draft',
                    'audience_kind' => isset($audience['kind']) ? (string) $audience['kind'] : null,
                    'created_source' => isset($row['created_source']) ? (string) $row['created_source'] : null,
                    'created_at' => isset($row['created_at']) ? (string) $row['created_at'] : null,
                    'updated_at' => isset($row['updated_at']) ? (string) $row['updated_at'] : null,
                    'started_at' => isset($row['started_at']) ? (string) $row['started_at'] : null,
                    'archived_at' => isset($row['archived_at']) ? (string) $row['archived_at'] : null,
                    'dashboard_url' => $oneSignal->journeyDashboardUrl($id),
                ];
            }

            return $out;
        });
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{journeys: list<array<string, mixed>>, error: ?string}
     */
    public static function tryAll(?OneSignalService $oneSignal = null): array
    {
        try {
            return [
                'journeys' => static::all($oneSignal),
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'journeys' => [],
                'error' => $e->getMessage(),
            ];
        }
    }
}
