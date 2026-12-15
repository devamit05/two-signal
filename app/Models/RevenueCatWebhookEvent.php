<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevenueCatWebhookEvent extends Model
{
    protected $table = 'revenuecat_webhook_events';

    protected $fillable = [
        'rc_event_id',
        'type',
        'app_user_id_raw',
        'event_timestamp',
        'payload',
        'processed_at',
        'attempts',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'event_timestamp' => 'datetime',
            'processed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
