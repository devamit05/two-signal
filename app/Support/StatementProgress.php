<?php

namespace App\Support;

class StatementProgress
{
    public const VOUCHER_20_CREDITS = 2000;

    public const VOUCHER_50_CREDITS = 5000;

    /**
     * @param  array<string, mixed>  $context
     * @return array{balance: ?int, currency: string}
     */
    public static function fromContext(array $context): array
    {
        $value = $context['credits'] ?? $context['points'] ?? null;

        return [
            'balance' => is_numeric($value) ? (int) $value : null,
            'currency' => static::currencySymbol([
                'currency' => $context['currency'] ?? $context['currency_code'] ?? null,
                'country' => $context['country'] ?? null,
                'country_code' => $context['country_code'] ?? null,
                'locale' => $context['locale'] ?? null,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    public static function currencySymbol(array $tags = []): string
    {
        $known = LocationCurrency::knownSymbol((string) ($tags['currency'] ?? ''));
        if ($known !== null) {
            return $known;
        }

        $code = LocationCurrency::codeFromCountry((string) ($tags['country'] ?? $tags['country_code'] ?? ''));
        if ($code !== null) {
            return LocationCurrency::symbolFromCode($code);
        }

        $locale = strtolower((string) ($tags['locale'] ?? ''));

        return match (true) {
            str_contains($locale, 'en_us') => '$',
            str_contains($locale, 'en_au') => 'A$',
            str_contains($locale, 'en_ca') => 'C$',
            default => '£',
        };
    }

    public static function qualifyLine(?int $balance, string $currencySymbol = '£'): ?string
    {
        if ($balance === null) {
            return null;
        }

        if ($balance < self::VOUCHER_20_CREDITS) {
            $remaining = self::VOUCHER_20_CREDITS - $balance;

            return 'You are '.$remaining.' Brick Credits away from qualifying for a '
                .$currencySymbol.'20 LEGO e-gift card.';
        }

        if ($balance < self::VOUCHER_50_CREDITS) {
            $remaining = self::VOUCHER_50_CREDITS - $balance;

            return 'You are '.$remaining.' Brick Credits away from qualifying for a '
                .$currencySymbol.'50 LEGO e-gift card.';
        }

        return 'You have enough Brick Credits to redeem a LEGO e-gift card.';
    }

    public static function bar(?int $balance): string
    {
        if ($balance === null) {
            return '';
        }

        $target = $balance < self::VOUCHER_20_CREDITS
            ? self::VOUCHER_20_CREDITS
            : self::VOUCHER_50_CREDITS;
        $remaining = max(0, $target - min($balance, $target));
        $earned = min($balance, $target);

        if ($remaining === 0) {
            $earnedWidth = 100;
        } elseif ($earned === 0) {
            $earnedWidth = 0;
        } else {
            $earnedWidth = min(78, max(22, (int) round($earned / $target * 100)));
        }

        $earnedCell = '<td width="'.$earnedWidth.'%" valign="middle" style="width:'.$earnedWidth.'%;background:#3aa0d8;padding:8px 10px;font-family:Arial,Helvetica,sans-serif;color:#ffffff">'
            .'<div style="font-size:16px;line-height:1.1;font-weight:700">'.e((string) $earned).'</div>'
            .'<div style="font-size:11px;line-height:1.2">Earned</div>'
            .'</td>';
        $restCell = '<td width="'.(100 - $earnedWidth).'%" valign="middle" align="right" style="width:'.(100 - $earnedWidth).'%;background:#f3f5f7;padding:8px 10px;font-family:Arial,Helvetica,sans-serif;color:#8b95a1;text-align:right">'
            .'<div style="font-size:16px;line-height:1.1;font-weight:700;text-align:right">'.e((string) $remaining).'</div>'
            .'<div style="font-size:11px;line-height:1.2;text-align:right">to go</div>'
            .'</td>';

        if ($earnedWidth === 0) {
            $earnedCell = '<td width="28%" valign="middle" style="width:28%;background:#f3f5f7;padding:8px 10px;font-family:Arial,Helvetica,sans-serif;color:#8b95a1">'
                .'<div style="font-size:16px;line-height:1.1;font-weight:700">0</div>'
                .'<div style="font-size:11px;line-height:1.2">Earned</div>'
                .'</td>';
            $restCell = '<td width="72%" valign="middle" align="right" style="width:72%;background:#f3f5f7;padding:8px 10px;font-family:Arial,Helvetica,sans-serif;color:#8b95a1;text-align:right">'
                .'<div style="font-size:16px;line-height:1.1;font-weight:700;text-align:right">'.e((string) $remaining).'</div>'
                .'<div style="font-size:11px;line-height:1.2;text-align:right">to go</div>'
                .'</td>';
        }

        if ($earnedWidth === 100) {
            $restCell = '';
        }

        return '<table role="presentation" class="voucher-progress-bar" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #d9dee5;border-collapse:separate">'
            .'<tr>'.$earnedCell.$restCell.'</tr></table>';
    }

    public static function message(?int $balance, string $currencySymbol = '£'): ?string
    {
        if ($balance === null) {
            return null;
        }

        if ($balance < self::VOUCHER_20_CREDITS) {
            return self::awayMessage(self::VOUCHER_20_CREDITS - $balance, $currencySymbol.'20 LEGO Gift Voucher');
        }

        if ($balance < self::VOUCHER_50_CREDITS) {
            return self::awayMessage(self::VOUCHER_50_CREDITS - $balance, $currencySymbol.'50 gift voucher');
        }

        return 'You are now able to redeem LEGO Gift vouchers.';
    }

    public static function monthsUntil(int $remaining, int $creditsPerMonth = SubscriptionPlan::MONTHLY_CREDITS): int
    {
        return max(1, (int) ceil($remaining / max(1, $creditsPerMonth)));
    }

    private static function awayMessage(int $remaining, string $target): string
    {
        $months = self::monthsUntil($remaining);
        $label = $months === 1 ? '1 month' : $months.' months';

        return 'You are '.number_format($remaining).' away from a '.$target
            .', with gifted credits you will reach that in at least '.$label;
    }

    public static function section(?int $balance, string $currencySymbol = '£'): string
    {
        if ($balance === null) {
            return '';
        }

        $progress = self::message($balance, $currencySymbol);
        $html = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 20px">'
            .'<tr><td style="padding:16px 18px;background:#f7f3ea;border:1px solid #d5cdb8;border-radius:8px">'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#6b6354;margin:0 0 6px">Balance</div>'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:700;color:#0f6e56;margin:0 0 8px">'.e(number_format($balance)).' credits</div>';

        if ($progress !== null) {
            $html .= '<p style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1a211c;margin:0">'.e($progress).'</p>';
        }

        return $html.'</td></tr></table>';
    }
}
