<?php

namespace App\Models;

use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    public function getConnectionName(): ?string
    {
        return SupabaseAudiences::enabled() ? SupabaseAudiences::connection() : null;
    }

    protected $fillable = [
        'name',
        'channel',
        'subject',
        'heading',
        'body',
        'url',
        'image_url',
        'youtube_url',
    ];
}
