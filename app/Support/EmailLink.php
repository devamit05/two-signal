<?php

namespace App\Support;

class EmailLink
{
    /**
     * @return list<string>
     */
    public static function schemes(): array
    {
        $scheme = strtolower((string) config('deeplinks.scheme', 'bricksearchapp'));

        return array_values(array_unique(array_filter([
            'https',
            'http',
            $scheme !== '' ? $scheme : 'bricksearchapp',
        ])));
    }

    public static function prefix(): string
    {
        $prefix = (string) config('deeplinks.prefix', 'bricksearchapp://bricksearch.app/');

        return $prefix !== '' ? $prefix : 'bricksearchapp://bricksearch.app/';
    }

    public static function schemeAlternation(): string
    {
        return implode('|', array_map(
            fn (string $scheme) => preg_quote($scheme, '/'),
            self::schemes()
        ));
    }

    public static function isAllowed(string $url): bool
    {
        if (! preg_match('/^([a-z][a-z0-9+.-]*):\/\/[^\s<>"\']+$/i', $url, $match)) {
            return false;
        }

        return in_array(strtolower($match[1]), self::schemes(), true);
    }

    public static function normalize(?string $value, bool $deeplink = false): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (! preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
            $value = $deeplink
                ? self::prefix().ltrim($value, '/')
                : 'https://'.$value;
        }

        return self::isAllowed($value) ? $value : null;
    }

    public static function isDeeplink(string $url): bool
    {
        $scheme = strtolower((string) config('deeplinks.scheme', 'bricksearchapp'));

        return str_starts_with(strtolower($url), $scheme.'://');
    }
}
