<?php

namespace App\Models;

use App\Support\SubscriberStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AppUser extends Model
{
    protected $table = 'app_users';

    protected $fillable = [
        'name',
        'user_id',
        'onesignal_id',
        'revenuecat_id',
        'collection',
        'wishlist',
        'favourite_theme',
        'is_subscriber',
        'first_seen',
        'last_seen',
        'platform',
        'tags',
    ];

    protected function casts(): array
    {
        return [
            'collection' => 'array',
            'wishlist' => 'array',
            'tags' => 'array',
            'is_subscriber' => 'boolean',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
        ];
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(SubscriberSubscription::class);
    }

    public function subscriptionPeriods(): HasMany
    {
        return $this->hasMany(SubscriptionPeriod::class);
    }

    public function pushDevices(): HasMany
    {
        return $this->hasMany(PushDevice::class);
    }

    public function scopeSubscribers(Builder $query): Builder
    {
        return SubscriberStatus::applyActiveConstraint($query, true);
    }

    public function scopeNonSubscribers(Builder $query): Builder
    {
        return SubscriberStatus::applyActiveConstraint($query, false);
    }

    public function isActiveSubscriber(): bool
    {
        if ($this->is_subscriber) {
            return true;
        }

        return SubscriberStatus::isActiveFromTags(is_array($this->tags) ? $this->tags : null);
    }

    public function scopePlatform(Builder $query, string $platform): Builder
    {
        return $query->where('platform', $platform);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('user_id', 'like', $like)
                ->orWhere('onesignal_id', 'like', $like)
                ->orWhere('revenuecat_id', 'like', $like)
                ->orWhere('favourite_theme', 'like', $like)
                ->orWhere('tags', 'like', $like);
        });
    }

    public function collectionCount(): int
    {
        return is_array($this->collection) ? count($this->collection) : 0;
    }

    public function wishlistCount(): int
    {
        return is_array($this->wishlist) ? count($this->wishlist) : 0;
    }

    public function displayName(): string
    {
        if (filled($this->name)) {
            return (string) $this->name;
        }

        $tags = is_array($this->tags) ? $this->tags : [];
        $fromTags = trim((string) ($tags['bs_name'] ?? $tags['name'] ?? $tags['bs_first_name'] ?? ''));

        return $fromTags !== '' ? $fromTags : ($this->user_id ?: 'Unknown');
    }
}
