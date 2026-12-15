<?php

namespace App\Models;

use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AudienceMember extends Model
{
    protected $guarded = [
        'id',
        'local_audience_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'last_statement_sent_at' => 'datetime',
        ];
    }

    public function getConnectionName(): ?string
    {
        return SupabaseAudiences::enabled() ? SupabaseAudiences::connection() : null;
    }

    /**
     * @return BelongsTo<LocalAudience, $this>
     */
    public function audience(): BelongsTo
    {
        return $this->belongsTo(LocalAudience::class, 'local_audience_id');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        $like = '%'.$term.'%';
        $driver = $query->getConnection()->getDriverName();

        return $query->where(function (Builder $q) use ($like, $driver) {
            $q->where('display_name', 'like', $like)
                ->orWhere('firebase_uid', 'like', $like)
                ->orWhere('onesignal_player_id', 'like', $like)
                ->orWhere('revenuecat_id', 'like', $like)
                ->orWhere('currency', 'like', $like)
                ->orWhere('product_id', 'like', $like);

            if ($driver === 'pgsql') {
                $q->orWhereRaw('tags::text ilike ?', [$like]);
            } else {
                $q->orWhere('tags', 'like', $like);
            }
        });
    }

    public function displayName(): string
    {
        return $this->display_name ?: ($this->firebase_uid ?: 'Unknown');
    }

    public static function latestForUser(?AppUser $user, string $externalId = ''): ?self
    {
        if ($user === null && $externalId === '') {
            return null;
        }

        try {
            return static::query()
                ->where(function ($query) use ($user, $externalId) {
                    if (filled($user?->onesignal_id)) {
                        $query->orWhere('onesignal_player_id', $user->onesignal_id);
                    }
                    if (filled($user?->user_id)) {
                        $query->orWhere('firebase_uid', $user->user_id);
                    }
                    if (filled($user?->revenuecat_id)) {
                        $query->orWhere('revenuecat_id', $user->revenuecat_id);
                    }
                    if ($externalId !== '') {
                        $query->orWhere('firebase_uid', $externalId)
                            ->orWhere('revenuecat_id', $externalId);
                    }
                })
                ->orderByDesc('updated_at')
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Columns that belong to the member record itself, not a OneSignal tag.
     *
     * @return list<string>
     */
    public static function reservedColumns(): array
    {
        return [
            'id',
            'local_audience_id',
            'firebase_uid',
            'onesignal_player_id',
            'revenuecat_id',
            'display_name',
            'currency',
            'product_id',
            'last_statement_sent_at',
            'tags',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Tag keys that already have a dedicated member column.
     *
     * @return array<string, string>
     */
    public static function tagKeyColumnAliases(): array
    {
        return [
            'firebase_uid' => 'firebase_uid',
            'firebase_id' => 'firebase_uid',
            'firebaseuid' => 'firebase_uid',
            'onesignal_id' => 'onesignal_player_id',
            'player_id' => 'onesignal_player_id',
            'revenuecat_id' => 'revenuecat_id',
            'revenuecat_user_id' => 'revenuecat_id',
            'display_name' => 'display_name',
            'bs_name' => 'display_name',
            'currency' => 'currency',
            'product_id' => 'product_id',
            'rc_product_id' => 'product_id',
        ];
    }

    public static function columnForTagKey(string $key): ?string
    {
        $key = strtolower(trim($key));
        if ($key === '') {
            return null;
        }

        if (isset(static::tagKeyColumnAliases()[$key])) {
            return static::tagKeyColumnAliases()[$key];
        }

        $column = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
        $column = trim($column, '_');
        if ($column === '') {
            return null;
        }
        if (preg_match('/^[0-9]/', $column) === 1) {
            $column = 'tag_'.$column;
        }
        if (in_array($column, static::reservedColumns(), true)) {
            $column = 'tag_'.$column;
        }

        return substr($column, 0, 63);
    }

    /**
     * @param  list<string>  $tagKeys
     */
    public static function ensureTagColumns(array $tagKeys): void
    {
        $model = new static;
        $connection = $model->getConnectionName() ?? (string) config('database.default');
        $table = $model->getTable();
        $existing = Schema::connection($connection)->getColumnListing($table);
        $missing = [];

        foreach ($tagKeys as $key) {
            $column = static::columnForTagKey((string) $key);
            if ($column === null || in_array($column, static::reservedColumns(), true) || in_array($column, $existing, true)) {
                continue;
            }
            $missing[$column] = true;
            $existing[] = $column;
        }

        if ($missing === []) {
            return;
        }

        Schema::connection($connection)->table($table, function (Blueprint $table) use ($missing) {
            foreach (array_keys($missing) as $column) {
                $table->text($column)->nullable();
            }
        });
    }

    /**
     * OneSignal tag columns currently on the table, in name order.
     *
     * @return list<string>
     */
    public static function tagColumns(): array
    {
        try {
            $model = new static;
            $connection = $model->getConnectionName() ?? (string) config('database.default');
            $columns = Schema::connection($connection)->getColumnListing($model->getTable());
        } catch (\Throwable) {
            return [];
        }
        $tagColumns = array_values(array_filter(
            $columns,
            fn (string $column) => ! in_array($column, static::reservedColumns(), true)
        ));
        sort($tagColumns);

        return $tagColumns;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @return array<string, string|null>
     */
    public static function attributesFromTags(array $tags): array
    {
        $attributes = [];
        foreach ($tags as $key => $value) {
            $column = static::columnForTagKey((string) $key);
            if ($column === null) {
                continue;
            }
            if (is_bool($value)) {
                $stored = $value ? 'true' : 'false';
            } elseif (is_scalar($value) || $value === null) {
                $stored = $value === null ? null : (string) $value;
            } else {
                $stored = json_encode($value);
            }
            if ($stored === '') {
                $stored = null;
            }
            $attributes[$column] = $stored;
        }

        return $attributes;
    }
}
