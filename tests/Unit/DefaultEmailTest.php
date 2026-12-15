<?php

namespace Tests\Unit;

use App\Support\DefaultEmail;
use App\Support\EmailHtml;
use App\Support\StatementHtml;
use Tests\TestCase;

class DefaultEmailTest extends TestCase
{
    public function test_default_body_is_a_branded_letter_and_not_a_credits_statement(): void
    {
        $html = DefaultEmail::body(DefaultEmail::LOGO);

        $this->assertStringContainsString('alt="Brick Search"', $html);
        $this->assertStringContainsString(DefaultEmail::LOGO, $html);
        $this->assertStringContainsString('Hello {{ first_name | default: \'there\' }},', $html);
        $this->assertStringContainsString('Open Brick Search', $html);
        $this->assertStringContainsString('https://bricksearch.app', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertFalse(StatementHtml::isStatement(DefaultEmail::SUBJECT, DefaultEmail::NAME, $html));
    }

    public function test_sent_wrapper_skips_the_wordmark_when_the_body_already_has_the_logo(): void
    {
        $branded = EmailHtml::document(DefaultEmail::body(DefaultEmail::LOGO), null, DefaultEmail::SUBJECT);
        $plain = EmailHtml::document('Hello from the desk');

        $this->assertStringContainsString('alt="Brick Search"', $branded);
        $this->assertStringNotContainsString('BrickSearch', $branded);
        $this->assertStringNotContainsString('color:#0f6e56', $branded);
        $this->assertStringContainsString('BrickSearch', $plain);
        $this->assertStringContainsString('color:#0f6e56', $plain);
    }
}
