<?php

namespace Tests\Unit;

use App\Models\AppUser;
use App\Support\LiquidPreview;
use App\Support\StatementHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PreviewCustomerNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_statement_preview_uses_the_revenuecat_display_name(): void
    {
        config([
            'onesignal.app_id' => '',
            'onesignal.rest_api_key' => '',
            'revenuecat.enabled' => true,
            'revenuecat.project_id' => 'proj-1',
            'revenuecat.api_key' => 'rc-key',
            'revenuecat.api_base' => 'https://api.revenuecat.com/v2',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            if (str_contains($url, '/customers?') || str_ends_with($path, '/customers')) {
                return Http::response(['items' => [['id' => 'andrew']]]);
            }
            if (str_contains($path, '/subscriptions')) {
                return Http::response(['items' => [[
                    'status' => 'active',
                    'gives_access' => true,
                    'product_id' => 'prod-annual',
                    'starts_at' => 1730889167450,
                ]]]);
            }
            if (str_contains($path, '/customers/andrew')) {
                return Http::response([
                    'id' => 'andrew',
                    'attributes' => ['items' => [
                        ['name' => '$email', 'value' => 'andrewtuft9@gmail.com'],
                        ['name' => '$displayName', 'value' => 'Andrew Tuft'],
                    ]],
                ]);
            }

            return Http::response(['message' => 'not found'], 404);
        });

        $user = AppUser::query()->create([
            'name' => '',
            'user_id' => 'WAWnPC0ycxgXwvYvsAlgNpyyz3D2',
            'tags' => ['bs_email' => 'andrewtuft9@gmail.com'],
        ]);

        $context = LiquidPreview::contextForUser($user)['context'];
        $subject = LiquidPreview::render(StatementHtml::DEFAULT_SUBJECT, $context);
        $body = LiquidPreview::render('Account holder {{ name }}', $context);

        $this->assertSame('Andrew', $context['first_name']);
        $this->assertSame('Andrew Tuft', $context['name']);
        $this->assertSame('Andrew, your Brick Search credits statement is ready', $subject);
        $this->assertSame('Account holder Andrew Tuft', $body);
        $this->assertStringNotContainsString('Collector', $subject.' '.$body);
    }
}
