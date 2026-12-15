<?php

namespace App\Support;

class DefaultEmail
{
    public const NAME = 'Default';

    public const LOGO = 'https://bricksearch.app/assets/BS%20LOGO%20BLUE-STACK.png';

    public const SUBJECT = 'A note from Brick Search';

    /**
     * Starter body for a one-off email. Pass "{}" to keep the logo slot that
     * compose fills from the template image URL.
     */
    public static function body(string $logoUrl = '{}'): string
    {
        $logo = e($logoUrl);
        $font = 'font-family:Arial,Helvetica,sans-serif';
        $ink = 'color:#1c2430';
        $muted = 'color:#5c6b7a';

        return <<<HTML
<!-- Starter email. Replace the headline, paragraphs, and button before sending. -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="{$font};{$ink};">
  <tr>
    <td align="center" style="padding:0 0 22px;{$font};text-align:center;">
      <a href="https://bricksearch.app" target="_blank" style="text-decoration:none;">
        <img src="{$logo}" alt="Brick Search" width="148" style="display:block;width:148px;max-width:148px;height:auto;border:0;outline:none;text-decoration:none;margin:0 auto;">
      </a>
    </td>
  </tr>
  <tr>
    <td style="padding:0 0 14px;{$font};font-size:22px;line-height:1.3;font-weight:700;{$ink};">
      Hello {{ first_name | default: 'there' }},
    </td>
  </tr>
  <tr>
    <td style="padding:0 0 14px;{$font};font-size:16px;line-height:1.55;{$ink};">
      Here is a short update from Brick Search.
    </td>
  </tr>
  <tr>
    <td style="padding:0 0 22px;{$font};font-size:16px;line-height:1.55;{$ink};">
      Replace this paragraph with the one thing you want the reader to know. One idea, in plain language, works better than a long list.
    </td>
  </tr>
  <tr>
    <td align="left" style="padding:0 0 24px;{$font};">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0">
        <tr>
          <td align="center" bgcolor="#289dcc" style="border-radius:8px;background:#289dcc;">
            <a href="https://bricksearch.app" target="_blank" style="display:inline-block;padding:12px 22px;{$font};font-size:15px;line-height:1.2;font-weight:700;color:#ffffff;text-decoration:none;">Open Brick Search</a>
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td style="padding:0 0 4px;{$font};font-size:16px;line-height:1.55;{$ink};">
      Thanks,<br>The Brick Search team
    </td>
  </tr>
  <tr>
    <td style="padding:20px 0 0;border-top:1px solid #e6e8eb;{$font};font-size:12px;line-height:1.5;{$muted};">
      You are receiving this because you have a Brick Search account.
      <a href="https://bricksearch.app" target="_blank" style="{$font};color:#289dcc;text-decoration:underline;">bricksearch.app</a>
    </td>
  </tr>
</table>
HTML;
    }
}
