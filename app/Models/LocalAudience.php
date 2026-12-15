<?php

namespace App\Models;

use App\Services\OneSignalService;
use App\Support\OneSignalNamedUsers;
use App\Support\SegmentCatalog;
use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class LocalAudience extends Model
{
    protected $table = 'segments';

    protected $fillable = [
        'name',
        'description',
        'segment_keys',
        'tag_filters',
        'app_user_ids',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'segment_keys' => 'array',
            'tag_filters' => 'array',
            'app_user_ids' => 'array',
        ];
    }

    public function getConnectionName(): ?string
    {
        return SupabaseAudiences::enabled() ? SupabaseAudiences::connection() : null;
    }

    /**
     * @return HasMany<AudienceMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(AudienceMember::class, 'local_audience_id');
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = array_values(array_filter((array) $this->segment_keys));

        return $keys !== [] ? $keys : ['all'];
    }

    /**
     * @return list<array{key: string, value: string}>
     */
    public function tags(): array
    {
        $out = [];
        $seen = [];
        foreach ((array) $this->tag_filters as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($key === '' || $value === '') {
                continue;
            }
            $id = $key.'='.$value;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = ['key' => $key, 'value' => $value];
        }

        return $out;
    }

    public function audienceLabel(): string
    {
        return SegmentCatalog::audienceLabel($this->keys(), $this->tags());
    }

    public function refreshesFromOneSignal(): bool
    {
        return OneSignalNamedUsers::hasNameTag($this->tags());
    }

    public function isFrozen(): bool
    {
        if ($this->refreshesFromOneSignal()) {
            if (SupabaseAudiences::membersTableReady()) {
                return $this->members()->exists();
            }

            return is_array($this->app_user_ids);
        }

        return is_array($this->app_user_ids);
    }

    /**
     * Matched app_users ids when this audience was built from OneSignal (legacy / non-Supabase).
     * Null means it is still a live filter, not a frozen list.
     *
     * @return list<int>|null
     */
    public function memberIds(): ?array
    {
        if ($this->refreshesFromOneSignal() && SupabaseAudiences::membersTableReady()) {
            return $this->isFrozen() ? [] : null;
        }

        if (! Schema::connection($this->getConnectionName() ?? config('database.default'))->hasColumn($this->getTable(), 'app_user_ids')
            || ! is_array($this->app_user_ids)) {
            return null;
        }

        return array_values(array_map('intval', $this->app_user_ids));
    }

    public function matchCount(): ?int
    {
        if (! SupabaseAudiences::membersTableReady()) {
            return null;
        }

        try {
            return $this->members()->count();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Re-import matching people from OneSignal (and RevenueCat location/currency).
     *
     * @return array{members: list<array<string, mixed>>, member_count: int, onesignal_count: int, imported: int, skipped: int}|null
     */
    public function refreshFromOneSignal(?OneSignalService $oneSignal = null): ?array
    {
        if (! $this->refreshesFromOneSignal()) {
            return null;
        }

        $oneSignal ??= app(OneSignalService::class);
        if (! $oneSignal->isConfigured() || ! SupabaseAudiences::membersTableReady()) {
            return null;
        }

        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }
        set_time_limit(0);

        $resolved = app(OneSignalNamedUsers::class)->resolve($this->keys(), $this->tags(), $oneSignal, false);
        $this->syncMembersFromOneSignal($resolved['members']);

        return $resolved;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function syncMembersFromOneSignal(array $rows): void
    {
        $rows = $this->dedupeMemberRows($rows);
        $tagKeys = [];
        foreach ($rows as $row) {
            foreach (array_keys((array) ($row['tags'] ?? [])) as $key) {
                $tagKeys[(string) $key] = true;
            }
        }
        AudienceMember::ensureTagColumns(array_keys($tagKeys));

        $this->members()->delete();

        if ($rows !== []) {
            $now = now();
            foreach (array_chunk($rows, 200) as $chunk) {
                $this->members()->createMany(array_map(function (array $row) use ($now) {
                    $tags = is_array($row['tags'] ?? null) ? $row['tags'] : [];

                    return array_merge(AudienceMember::attributesFromTags($tags), [
                        'firebase_uid' => $row['firebase_uid'] ?? null,
                        'onesignal_player_id' => $row['onesignal_player_id'] ?? null,
                        'revenuecat_id' => $row['revenuecat_id'] ?? null,
                        'display_name' => $row['display_name'] ?? null,
                        'currency' => $row['currency'] ?? ($tags['currency'] ?? null),
                        'product_id' => $row['product_id'] ?? ($tags['product_id'] ?? null),
                        'tags' => $tags,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }, $chunk));
            }
        }

        if (Schema::connection($this->getConnectionName() ?? config('database.default'))->hasColumn($this->getTable(), 'app_user_ids')) {
            $this->forceFill(['app_user_ids' => null])->save();
        }
    }

    /**
     * Keep the latest row for each OneSignal player (then Firebase uid).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function dedupeMemberRows(array $rows): array
    {
        $byKey = [];
        $anonymous = [];
        foreach ($rows as $row) {
            $player = trim((string) ($row['onesignal_player_id'] ?? ''));
            $firebase = trim((string) ($row['firebase_uid'] ?? ''));
            $key = $player !== '' ? 'os:'.$player : ($firebase !== '' ? 'fb:'.$firebase : '');
            if ($key === '') {
                $anonymous[] = $row;

                continue;
            }
            $byKey[$key] = $row;
        }

        return array_values(array_merge(array_values($byKey), $anonymous));
    }

    /**
     * @return list<int>|null
     */
    public function legacyMemberIdsForSend(): ?array
    {
        if (! is_array($this->app_user_ids)) {
            return null;
        }

        return array_values(array_map('intval', $this->app_user_ids));
    }

    /**
     * @return array{0: list<string>, 1: list<array{key: string, value: string}>}
     */
    public static function prefillFromRequest(Request $request, array $preselect, array $preselectTags): array
    {
        if ($request->old()) {
            return [$preselect, $preselectTags];
        }

        if (! $request->filled('audience')) {
            return [$preselect, $preselectTags];
        }

        $saved = static::query()->find($request->integer('audience'));
        if (! $saved) {
            return [$preselect, $preselectTags];
        }

        $keys = $saved->keys();
        $tags = $saved->tags();

        return [
            $keys !== [] ? $keys : ['all'],
            $tags !== [] ? $tags : [['key' => '', 'value' => '']],
        ];
    }
}
