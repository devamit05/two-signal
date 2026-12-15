<?php

namespace Tests\Feature;

use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\DefaultEmail;
use App\Support\StatementHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateComposeTest extends TestCase
{
    use RefreshDatabase;

    public function test_points_statement_template_prefills_html_body_in_textarea(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => 'Points statement',
            'channel' => 'email',
            'subject' => StatementHtml::DEFAULT_SUBJECT,
            'body' => StatementHtml::defaultEmailBody('{}'),
            'image_url' => 'https://bricksearch.app/assets/BS%20LOGO%20BLUE-STACK.png',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('email.create', ['template' => $template->id]))
            ->assertOk()
            ->assertSee('chip-field-source', false)
            ->assertSee('{{ statement_period }}', false)
            ->assertSee('BS%20LOGO%20BLUE-STACK.png', false)
            ->assertSee('id="refresh-preview"', false)
            ->assertSee('id="preview-email-frame"', false)
            ->assertSee('DOMContentLoaded', false);
    }

    public function test_empty_statement_template_body_uses_default_html(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => 'Points statement',
            'channel' => 'email',
            'subject' => StatementHtml::DEFAULT_SUBJECT,
            'body' => '',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('email.create', ['template' => $template->id]))
            ->assertOk()
            ->assertSee('Credits statement', false)
            ->assertSee('{{ credits }}', false);
    }

    public function test_default_template_prefills_a_branded_letter(): void
    {
        $template = MessageTemplate::query()->create([
            'name' => DefaultEmail::NAME,
            'channel' => 'email',
            'subject' => DefaultEmail::SUBJECT,
            'body' => DefaultEmail::body(),
            'image_url' => DefaultEmail::LOGO,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('email.create', ['template' => $template->id]))
            ->assertOk()
            ->assertSee('chip-field-source', false)
            ->assertSee(DefaultEmail::LOGO, false)
            ->assertSee("Hello {{ first_name | default: 'there' }},")
            ->assertSee('Open Brick Search', false)
            ->assertDontSee('src="{}"');
    }
}
