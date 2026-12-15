<?php

namespace Tests\Unit;

use App\Support\EmailHtml;
use App\Support\EmailLink;
use App\Support\YouTubeVideo;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class YouTubeVideoTest extends TestCase
{
    #[DataProvider('validUrls')]
    public function test_it_parses_youtube_urls(string $url, string $id): void
    {
        $video = YouTubeVideo::parse($url);

        $this->assertNotNull($video);
        $this->assertSame($id, $video->id);
        $this->assertSame('https://www.youtube.com/watch?v='.$id, $video->watchUrl());
        $this->assertStringContainsString($id, $video->thumbnailUrl());
    }

    public function test_it_rejects_non_youtube_urls(): void
    {
        $this->assertNull(YouTubeVideo::parse('https://vimeo.com/123456'));
        $this->assertNull(YouTubeVideo::parse('not a url'));
        $this->assertNull(YouTubeVideo::parse(''));
    }

    public function test_email_embed_is_a_linked_thumbnail_not_an_iframe(): void
    {
        $html = YouTubeVideo::parse('https://youtu.be/dQw4w9wgGcQ')->emailEmbedHtml();

        $this->assertStringContainsString('img.youtube.com/vi/dQw4w9wgGcQ/hqdefault.jpg', $html);
        $this->assertStringContainsString('https://www.youtube.com/watch?v=dQw4w9wgGcQ', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    public function test_html_renderer_turns_body_links_and_the_embed_field_into_resend_html(): void
    {
        $html = EmailHtml::document(
            "Hello\nhttps://www.youtube.com/watch?v=aaaaaaaaaaa\nSee you",
            'https://youtu.be/dQw4w9wgGcQ'
        );

        $this->assertStringContainsString('Hello', $html);
        $this->assertStringContainsString('See you', $html);
        $this->assertStringContainsString('aaaaaaaaaaa', $html);
        $this->assertStringContainsString('dQw4w9wgGcQ', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('BrickSearch', $html);
    }

    public function test_html_templates_are_rewritten_to_arial(): void
    {
        $html = EmailHtml::fragment(
            '<table style="font-family:Georgia,\'Times New Roman\',serif"><tr><td style="font-family:\'Courier New\',Courier,monospace">Hi</td></tr></table>'
        );

        $this->assertStringContainsString('font-family:Arial,Helvetica,sans-serif', $html);
        $this->assertStringNotContainsString('Georgia', $html);
        $this->assertStringNotContainsString('Courier', $html);
    }

    public function test_labelled_hyperlinks_render_as_anchors(): void
    {
        $html = EmailHtml::fragment('Shop now: [View the deal](https://bricksearch.app/deal/123)');

        $this->assertStringContainsString('href="https://bricksearch.app/deal/123"', $html);
        $this->assertStringContainsString('View the deal', $html);
        $this->assertStringNotContainsString('[View the deal]', $html);
    }

    public function test_javascript_urls_are_not_turned_into_links(): void
    {
        $html = EmailHtml::fragment('[Click](javascript:alert(1))');

        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('[Click](javascript:alert(1))', $html);
    }

    public function test_deeplinks_render_as_anchors(): void
    {
        $html = EmailHtml::fragment('Open [this set](bricksearchapp://bricksearch.app/72037)');

        $this->assertStringContainsString('href="bricksearchapp://bricksearch.app/72037"', $html);
        $this->assertStringContainsString('this set', $html);
        $this->assertStringNotContainsString('[this set]', $html);
    }

    public function test_bare_deeplinks_are_auto_linked(): void
    {
        $html = EmailHtml::fragment('Open bricksearchapp://bricksearch.app/72037 now');

        $this->assertStringContainsString('href="bricksearchapp://bricksearch.app/72037"', $html);
    }

    public function test_deeplink_shortcut_is_prefixed(): void
    {
        $this->assertSame(
            'bricksearchapp://bricksearch.app/72037',
            EmailLink::normalize('72037', true)
        );
        $this->assertSame(
            'bricksearchapp://bricksearch.app/72037',
            EmailLink::normalize('bricksearchapp://bricksearch.app/72037', true)
        );
        $this->assertNull(EmailLink::normalize('javascript:alert(1)', true));
    }

    public function test_images_render_as_img_tags(): void
    {
        $html = EmailHtml::fragment('Hello ![Set photo](https://cdn.bricksearch.app/sets/72037.jpg)');

        $this->assertStringContainsString('src="https://cdn.bricksearch.app/sets/72037.jpg"', $html);
        $this->assertStringContainsString('alt="Set photo"', $html);
        $this->assertStringNotContainsString('![Set photo]', $html);
    }

    public function test_linked_images_wrap_the_img_in_an_anchor(): void
    {
        $html = EmailHtml::fragment('[![Set photo](https://cdn.bricksearch.app/sets/72037.jpg)](bricksearchapp://bricksearch.app/72037)');

        $this->assertStringContainsString('src="https://cdn.bricksearch.app/sets/72037.jpg"', $html);
        $this->assertStringContainsString('href="bricksearchapp://bricksearch.app/72037"', $html);
    }

    public function test_bare_image_urls_become_images_not_text_links(): void
    {
        $html = EmailHtml::fragment('See https://cdn.bricksearch.app/hero.png today');

        $this->assertStringContainsString('<img src="https://cdn.bricksearch.app/hero.png"', $html);
        $this->assertStringNotContainsString('>https://cdn.bricksearch.app/hero.png<', $html);
    }

    public function test_labelled_youtube_links_stay_as_hyperlinks(): void
    {
        $html = EmailHtml::fragment('See [this clip](https://youtu.be/dQw4w9wgGcQ)');

        $this->assertStringContainsString('this clip', $html);
        $this->assertStringContainsString('https://youtu.be/dQw4w9wgGcQ', $html);
        $this->assertStringNotContainsString('img.youtube.com', $html);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validUrls(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
            'short' => ['https://youtu.be/dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
            'embed' => ['https://www.youtube.com/embed/dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
            'shorts' => ['https://www.youtube.com/shorts/dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
            'bare host' => ['youtube.com/watch?v=dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
            'id only' => ['dQw4w9wgGcQ', 'dQw4w9wgGcQ'],
        ];
    }
}
