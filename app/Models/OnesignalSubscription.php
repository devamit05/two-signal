<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class OnesignalSubscription extends Model
{
    protected $fillable = [
        'onesignal_player_id',
        'external_user_id',
        'tags',
        'display_name',
        'invalid_identifier',
        'notification_types',
        'device_type',
        'subscription_created_at',
        'first_synced_at',
        'last_synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'subscription_created_at' => 'datetime',
            'first_synced_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function setSubscriptionCreatedAtAttribute(mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['subscription_created_at'] = null;

            return;
        }

        $this->attributes['subscription_created_at'] = Carbon::parse($value)->utc()->format('Y-m-d H:i:s');
    }
}
