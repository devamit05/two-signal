<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationCampaign extends Model
{
    protected $fillable = [
        'onesignal_id',
        'channel',
        'name',
        'subject',
        'heading',
        'body',
        'audience',
        'segment',
        'status',
        'scheduled_at',
        'sent_at',
        'recipients',
        'payload',
        'response',
        'error_message',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(PushDelivery::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'payload' => 'array',
            'response' => 'array',
        ];
    }
}
