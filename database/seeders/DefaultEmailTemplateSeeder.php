<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use App\Support\DefaultEmail;
use Illuminate\Database\Seeder;

class DefaultEmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        MessageTemplate::query()->updateOrCreate(
            ['name' => DefaultEmail::NAME, 'channel' => 'email'],
            [
                'subject' => DefaultEmail::SUBJECT,
                'heading' => null,
                'body' => DefaultEmail::body(),
                'url' => null,
                'image_url' => DefaultEmail::LOGO,
                'youtube_url' => null,
            ]
        );
    }
}
