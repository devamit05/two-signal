<?php

namespace App\Support;

class LocationCurrency
{
    /**
     * ISO country → ISO currency for Brick Search storefronts.
     *
     * @var array<string, string>
     */
    private const COUNTRY_CURRENCY = [
        'GB' => 'GBP',
        'UK' => 'GBP',
        'IM' => 'GBP',
        'JE' => 'GBP',
        'GG' => 'GBP',
        'US' => 'USD',
        'AU' => 'AUD',
        'NZ' => 'NZD',
        'CA' => 'CAD',
        'IE' => 'EUR',
        'DE' => 'EUR',
        'FR' => 'EUR',
        'ES' => 'EUR',
        'IT' => 'EUR',
        'NL' => 'EUR',
        'AT' => 'EUR',
        'BE' => 'EUR',
        'FI' => 'EUR',
        'PT' => 'EUR',
        'GR' => 'EUR',
        'SK' => 'EUR',
        'SI' => 'EUR',
        'EE' => 'EUR',
        'LV' => 'EUR',
        'LT' => 'EUR',
        'LU' => 'EUR',
        'CY' => 'EUR',
        'MT' => 'EUR',
        'SE' => 'SEK',
        'NO' => 'NOK',
        'DK' => 'DKK',
        'CH' => 'CHF',
        'JP' => 'JPY',
        'KR' => 'KRW',
        'SG' => 'SGD',
        'HK' => 'HKD',
        'PL' => 'PLN',
        'CZ' => 'CZK',
        'HU' => 'HUF',
        'RO' => 'RON',
        'BG' => 'BGN',
        'MX' => 'MXN',
        'BR' => 'BRL',
        'IN' => 'INR',
        'ZA' => 'ZAR',
    ];

    /**
     * @var array<string, string>
     */
    private const CODE_SYMBOL = [
        'GBP' => '£',
        'USD' => '$',
        'EUR' => '€',
        'AUD' => 'A$',
        'CAD' => 'C$',
        'NZD' => 'NZ$',
        'SEK' => 'kr',
        'NOK' => 'kr',
        'DKK' => 'kr',
        'CHF' => 'CHF',
        'JPY' => '¥',
        'KRW' => '₩',
        'SGD' => 'S$',
        'HKD' => 'HK$',
        'PLN' => 'zł',
        'CZK' => 'Kč',
        'HUF' => 'Ft',
        'RON' => 'lei',
        'BGN' => 'лв',
        'MXN' => 'MX$',
        'BRL' => 'R$',
        'INR' => '₹',
        'ZAR' => 'R',
    ];

    public static function codeFromCountry(?string $country): ?string
    {
        $country = strtoupper(trim((string) $country));
        if ($country === '') {
            return null;
        }
        if (strlen($country) > 2) {
            $country = match ($country) {
                'UNITED KINGDOM', 'GREAT BRITAIN', 'ENGLAND' => 'GB',
                'UNITED STATES', 'USA' => 'US',
                default => substr($country, 0, 2),
            };
        }

        return self::COUNTRY_CURRENCY[$country] ?? null;
    }

    public static function symbolFromCode(?string $code): string
    {
        return self::knownSymbol($code) ?? '£';
    }

    public static function knownSymbol(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $code = self::normalizeCode($value);
        if ($code !== null && isset(self::CODE_SYMBOL[$code])) {
            return self::CODE_SYMBOL[$code];
        }

        foreach (self::CODE_SYMBOL as $symbol) {
            if ($value === $symbol || strtoupper($value) === strtoupper($symbol)) {
                return $symbol;
            }
        }

        return null;
    }

    public static function normalizeCode(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));
        if ($value === '') {
            return null;
        }
        if (isset(self::CODE_SYMBOL[$value])) {
            return $value;
        }

        return self::codeFromCountry($value);
    }
}
