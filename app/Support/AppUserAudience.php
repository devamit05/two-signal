<?php

namespace App\Support;

use App\Models\AppUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class AppUserAudience
{
    private const CACHE_THEMES = 'app_user_audience.themes';
    /**
     * @param  array<string, mixed>  $filters
     */
    public static function queryFromFilters(array $filters): Builder
    {
        return AppUser::query()
            ->when(($filters['subscriber'] ?? '') === 'yes', fn ($q) => $q->subscribers())
            ->when(($filters['subscriber'] ?? '') === 'no', fn ($q) => $q->nonSubscribers())
            ->when(in_array($filters['platform'] ?? '', ['ios', 'android'], true), fn ($q) => $q->platform($filters['platform']))
            ->when(($filters['theme'] ?? '') !== '', fn ($q) => $q->where('favourite_theme', $filters['theme']))
            ->whereNotNull('onesignal_id')
            ->where('onesignal_id', '!=', '');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<int|string>|null  $selectedIds
     * @return list<string>
     */
    public static function resolveOneSignalIds(array $filters, ?array $selectedIds = null): array
    {
        if ($selectedIds) {
            return AppUser::query()
                ->whereIn('id', $selectedIds)
                ->whereNotNull('onesignal_id')
                ->where('onesignal_id', '!=', '')
                ->pluck('onesignal_id')
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        return static::queryFromFilters($filters)
            ->pluck('onesignal_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, string>
     */
    public static function themes(): Collection
    {
        /** @var list<string> $themes */
        $themes = Cache::remember(self::CACHE_THEMES, 600, function () {
            return AppUser::query()
                ->whereNotNull('favourite_theme')
                ->where('favourite_theme', '!=', '')
                ->distinct()
                ->orderBy('favourite_theme')
                ->pluck('favourite_theme')
                ->all();
        });

        return collect($themes);
    }

    public static function flushThemeCache(): void
    {
        Cache::forget(self::CACHE_THEMES);
    }
}
