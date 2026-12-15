<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use App\Support\StatementHtml;
use Illuminate\Database\Seeder;

class PointsStatementTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $logo = 'https://bricksearch.app/assets/BS%20LOGO%20BLUE-STACK.png';

        MessageTemplate::query()->updateOrCreate(
            ['name' => 'Points statement'],
            [
                'name' => 'Points statement',
                'channel' => 'email',
                'subject' => StatementHtml::DEFAULT_SUBJECT,
                'heading' => null,
                'body' => StatementHtml::defaultEmailBody('{}'),
                'url' => null,
                'image_url' => $logo,
                'youtube_url' => null,
            ]
        );
    }
}
