<?php

namespace App\Support;

use App\Models\MessageTemplate;

class StatementHtml
{
    public const DEFAULT_SUBJECT = '{{ first_name }}, your Brick Search credits statement is ready';

    public static function isStatement(string ...$parts): bool
    {
        $haystack = implode("\n", $parts);

        return (bool) preg_match('/statement|plan_section|voucher_progress|lego gift voucher/i', $haystack);
    }

    public static function subject(?string $subject, string ...$hints): string
    {
        $subject = trim((string) $subject);
        if ($subject !== '') {
            return $subject;
        }

        return self::isStatement(...$hints) ? self::DEFAULT_SUBJECT : '';
    }

    public static function section(SubscriptionPlan $plan, ?string $userId = null, ?string $email = null): string
    {
        if ($plan->autoRenew === true) {
            return self::renewingSection($plan, $userId, $email);
        }

        return self::standardSection($plan);
    }

    private static function standardSection(SubscriptionPlan $plan): string
    {
        $rows = [
            ['Credits', e($plan->creditsLine())],
            ['Started', e($plan->startedLabel())],
            ['Expires', e($plan->expiresLabel())],
            ['Auto-renew', $plan->autoRenewCellHtml('#fffcf6')],
        ];

        $details = '';
        foreach ($rows as [$label, $value]) {
            $details .= '<tr>'
                .'<td style="padding:3px 12px 3px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#d7eef7">'.e($label).'</td>'
                .'<td style="padding:3px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#fffcf6">'.$value.'</td>'
                .'</tr>';
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0">'
            .'<tr><td style="padding:16px 18px;background:#289dcc;border-radius:8px">'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#d7eef7;margin:0 0 6px">Plan</div>'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:700;color:#fffcf6;margin:0 0 10px">'.e($plan->name.', '.$plan->period).'</div>'
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0">'.$details.'</table>'
            .'</td></tr></table>';
    }

    private static function renewingSection(SubscriptionPlan $plan, ?string $userId, ?string $email): string
    {
        $userId = trim((string) $userId);
        $email = trim((string) $email);
        $label = 'font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.25;color:#d7e8f2';
        $value = 'font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.25;color:#ffffff;font-weight:600';

        $row = function (string $name, string $valueHtml, string $valueStyle) use ($label): string {
            return '<tr>'
                .'<td valign="middle" style="padding:4px 8px 4px 0;'.$label.'">'.e($name).'</td>'
                .'<td valign="middle" align="right" style="padding:4px 0;'.$valueStyle.'">'.$valueHtml.'</td>'
                .'</tr>';
        };

        $stacked = function (string $name, string $valueHtml, string $valueStyle) use ($label): string {
            return '<tr><td colspan="2" style="padding:2px 0 0;'.$label.'">'.e($name).'</td></tr>'
                .'<tr><td colspan="2" align="left" style="padding:1px 0 5px;'.$valueStyle.'">'.$valueHtml.'</td></tr>';
        };

        $rule = function (string $border, string $padding) : string {
            return '<tr><td colspan="2" style="padding:'.$padding.';border-top:'.$border.';font-size:0;line-height:0">&nbsp;</td></tr>';
        };

        $rows = '<tr>'
            .'<td valign="bottom" style="padding:0 8px 8px 0;'.$label.'">Subscription:</td>'
            .'<td valign="bottom" align="right" style="padding:0 0 8px;font-family:Arial,Helvetica,sans-serif;font-size:20px;line-height:1;font-weight:700;color:#ffffff;white-space:nowrap">'.e($plan->period).'</td>'
            .'</tr>'
            .$rule('2px solid #ffffff', '0 0 4px')
            .$row('Start:', e($plan->startedLabel()), $value)
            .$row('Expiry / Renewal:', e($plan->expiresLabel()), $value)
            .$row('Auto-renewal:', self::autoRenewOnSwitch(), $value)
            .$rule('1px solid #d7eef7', '4px 0 2px')
            .$stacked('User ID:', e($userId !== '' ? $userId : '—'), $value.';font-size:11px;font-weight:700')
            .$stacked('Email:', e($email !== '' ? $email : '—'), $value.';font-size:11px;font-weight:400');

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0">'
            .'<tr><td style="padding:14px 14px 10px;background:#289dcc;border-radius:16px">'
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;table-layout:fixed">'
            .'<col style="width:50%"><col style="width:50%">'
            .$rows.'</table>'
            .'</td></tr></table>';
    }

    private static function autoRenewOnSwitch(): string
    {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="right" style="width:40px;margin-left:auto">'
            .'<tr><td width="40" style="width:40px;background:#f4f7f8;border:1px solid #d5dde3;border-radius:11px;padding:1px;line-height:0;font-size:0">'
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="36" style="width:36px;border-collapse:separate;table-layout:fixed"><tr>'
            .'<td width="18" height="18" align="center" valign="middle" style="width:18px;height:18px;padding:0;font-family:Arial,Helvetica,sans-serif;font-size:9px;line-height:18px;font-weight:700;color:#1c2830;text-align:center">ON</td>'
            .'<td width="18" height="18" style="width:18px;height:18px;padding:0;background:#6cbf45;border-radius:9px;font-size:0;line-height:0">&nbsp;</td>'
            .'</tr></table>'
            .'</td></tr></table>';
    }

    public static function layout(string $statementHtml, string $planHtml): string
    {
        if ($planHtml === '') {
            return $statementHtml;
        }

        if ($statementHtml === '') {
            return $planHtml;
        }

        return '<style type="text/css">@media only screen and (max-width:620px){.statement-col{display:block!important;width:100%!important;max-width:100%!important;padding-left:0!important;padding-right:0!important}}</style>'
            .'<table role="presentation" class="statement-layout" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;table-layout:fixed">'
            .'<tr>'
            .'<td class="statement-col" valign="top" width="58%" style="width:58%;padding:0 16px 16px 0">'
            .$statementHtml
            .'</td>'
            .'<td class="statement-col" valign="top" width="42%" style="width:42%;padding:0 0 16px">'
            .$planHtml
            .'</td>'
            .'</tr></table>';
    }

    public static function inject(
        string $html,
        ?SubscriptionPlan $plan,
        bool $isStatement,
        ?int $balance = null,
        string $currencySymbol = '£',
        ?string $userId = null,
        ?string $email = null,
    ): string {
        $planSection = ($plan && $plan->active) ? self::section($plan, $userId, $email) : '';
        $balanceSection = StatementProgress::section($balance, $currencySymbol);
        $progress = StatementProgress::message($balance, $currencySymbol);

        if ($progress !== null) {
            $replaced = preg_replace(
                '/\{\{\s*voucher_progress\s*\}\}|<!--\s*statement-progress\s*-->/i',
                e($progress),
                $html,
                1,
                $progressCount
            );
            if (is_string($replaced) && $progressCount > 0) {
                $html = $replaced;
            }
        }

        $replaced = preg_replace('/\{\{\s*plan_section\s*\}\}|<!--\s*statement-plan\s*-->/i', $planSection, $html, 1, $planCount);
        if (is_string($replaced) && $planCount > 0) {
            $html = $replaced;
        }

        $replaced = preg_replace('/\{\{\s*balance_section\s*\}\}|<!--\s*statement-balance\s*-->/i', $balanceSection, $html, 1, $balanceCount);
        if (is_string($replaced) && $balanceCount > 0) {
            $html = $replaced;
        }

        if (! $isStatement) {
            return $html;
        }

        $hasPlan = ($planCount ?? 0) > 0
            || str_contains($html, 'Plan: ')
            || str_contains($html, '>Plan</div>');
        $hasBalance = ($balanceCount ?? 0) > 0
            || str_contains($html, 'away from a')
            || str_contains($html, 'able to redeem LEGO Gift')
            || str_contains($html, 'voucher-progress-bar')
            || str_contains($html, 'away from qualifying');

        $statement = $html;
        if ($balanceSection !== '' && ! $hasBalance && ! self::templateIncludesBalance($html)) {
            $statement = $balanceSection.$html;
        }

        if ($planSection !== '' && ! $hasPlan) {
            return self::layout($statement, $planSection);
        }

        return $statement;
    }

    public static function templateIncludesBalance(string $html): bool
    {
        if (preg_match('/\{\{\s*balance_section\s*\}\}|<!--\s*statement-balance\s*-->/i', $html)) {
            return true;
        }

        return (bool) preg_match('/>(?:Points|Credits)\s+balance</i', $html)
            || str_contains($html, 'voucher-progress-bar');
    }

    public static function composeBodyFromTemplate(?MessageTemplate $template): string
    {
        if ($template === null) {
            return '';
        }

        $body = trim((string) $template->body);
        if ($body !== '') {
            return self::applyLogoPlaceholder($body, $template->image_url);
        }

        if (! self::isStatement((string) $template->subject, (string) $template->name)) {
            return '';
        }

        $logo = trim((string) ($template->image_url ?? ''));
        if ($logo === '') {
            $logo = 'https://bricksearch.app/assets/BS%20LOGO%20BLUE-STACK.png';
        }

        return self::defaultEmailBody($logo);
    }

    public static function applyLogoPlaceholder(string $body, ?string $logoUrl): string
    {
        $logo = trim((string) $logoUrl);
        if ($logo === '') {
            return $body;
        }

        return str_replace('{}', $logo, $body);
    }

    public static function defaultEmailBody(string $logoUrl): string
    {
        $logo = e($logoUrl);

        $label = 'padding:7px 0;border-bottom:1px solid #e4e7eb;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.25;color:#8b95a1;vertical-align:middle';
        $value = 'padding:7px 0;border-bottom:1px solid #e4e7eb;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.25;font-weight:700;color:#1c2430;text-align:right;vertical-align:middle';
        $tipHead = 'font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:700;color:#1c2430;text-align:center;padding:0 6px 4px;border:none;border-bottom:none';
        $tipBody = 'font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:1.35;color:#5c6b7a;text-align:center;padding:0 6px;border:none;border-bottom:none';

        return <<<HTML
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;color:#1c2430;">
  <tr>
    <td align="center" style="padding:2px 0 8px;font-family:Arial,Helvetica,sans-serif;text-align:center;">
      <img src="{$logo}" alt="Brick Search" width="148" style="display:block;width:148px;max-width:148px;height:auto;border:0;margin:0 auto 10px;">
      <div style="font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:700;color:#1c2430;">Brick Credits statement</div>
    </td>
  </tr>
  <tr>
    <td style="border-top:2px solid #1c2430;font-size:0;line-height:0">&nbsp;</td>
  </tr>
  <tr>
    <td style="padding:6px 0 0;font-family:Arial,Helvetica,sans-serif;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
          <td style="{$label}">Statement<br>period</td>
          <td style="{$value}">{{ statement_period }}</td>
        </tr>
        <tr>
          <td style="{$label}">Brick Credits<br>earned<br><span style="font-size:11px;color:#a0a8b2;">Including loyalty bonus of {{ loyalty_bonus }}</span></td>
          <td style="{$value}">{{ credits_earned }}</td>
        </tr>
        <tr>
          <td style="{$label}">Brick Credits<br>redeemed</td>
          <td style="{$value}">{{ credits_redeemed }}</td>
        </tr>
        <tr>
          <td style="{$label}">Net earning</td>
          <td style="{$value}">{{ credits_net }}</td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td style="padding:10px 0 0;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6f8;">
        <tr>
          <td style="padding:10px 14px;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#8b95a1;">Balance</td>
          <td align="right" style="padding:8px 14px;font-family:Arial,Helvetica,sans-serif;text-align:right;">
            <div style="font-size:24px;line-height:1;font-weight:700;color:#1c2430;text-align:right;">{{ credits }}</div>
            <div style="font-size:11px;line-height:1.3;color:#8b95a1;margin-top:2px;text-align:right;">Brick Credits</div>
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td align="center" style="padding:12px 0 6px;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:700;color:#1c2430;text-align:center;">Your Brick Credits</td>
  </tr>
  <tr>
    <td style="border-top:2px solid #1c2430;font-size:0;line-height:0">&nbsp;</td>
  </tr>
  <tr>
    <td style="padding:10px 0 8px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.4;color:#1c2430;border:none;border-bottom:none;">{{ voucher_qualify }}</td>
  </tr>
  <tr>
    <td style="padding:0 0 12px;border:none;border-bottom:none;">{{ voucher_bar }}</td>
  </tr>
  <tr>
    <td style="padding:0;border:none;border-bottom:none;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:none;border-collapse:collapse;">
        <tr>
          <td width="33%" valign="top" style="{$tipHead}">Spend</td>
          <td width="34%" valign="top" style="{$tipHead}">Earn</td>
          <td width="33%" valign="top" style="{$tipHead}">Save</td>
        </tr>
        <tr>
          <td width="33%" valign="top" style="{$tipBody}">Every {{ currency }}1 spent at LEGO.com via the app earns 3 Brick Credits</td>
          <td width="34%" valign="top" style="{$tipBody}">Every Brick Search subscription also earns Brick Credits.</td>
          <td width="33%" valign="top" style="{$tipBody}">Redeem 2000 Brick Credits for a {{ currency }}20 LEGO e-gift card.</td>
        </tr>
      </table>
    </td>
  </tr>
</table>
HTML;
    }
}
