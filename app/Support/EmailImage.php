<?php

namespace App\Support;

class EmailImage
{
    public static function isSrc(string $url): bool
    {
        return (bool) preg_match('/^https?:\/\/[^\s<>"\']+$/i', $url);
    }

    public static function normalizeSrc(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (! preg_match('/^https?:\/\//i', $value)) {
            $value = 'https://'.$value;
        }

        return self::isSrc($value) ? $value : null;
    }

    public static function looksLikeImageUrl(string $url): bool
    {
        if (! self::isSrc($url)) {
            return false;
        }

        return (bool) preg_match('/\.(?:png|jpe?g|gif|webp|avif)(?:[?#].*)?$/i', $url);
    }

    public static function html(string $src, string $alt = '', ?string $href = null): string
    {
        $img = '<img src="'.e($src).'" alt="'.e($alt).'" width="560" style="display:block;width:100%;max-width:560px;height:auto;border:0;margin:16px 0">';

        if ($href && EmailLink::isAllowed($href)) {
            return '<a href="'.e($href).'" target="_blank" rel="noopener">'.$img.'</a>';
        }

        return $img;
    }
}
