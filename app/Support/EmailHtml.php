<?php

namespace App\Support;

class EmailHtml
{
    public const FONT = 'Arial,Helvetica,sans-serif';

    /**
     * Inner HTML fragment for compose preview.
     */
    public static function fragment(
        string $body,
        ?string $youtubeUrl = null,
        ?SubscriptionPlan $plan = null,
        bool $isStatement = false,
        ?int $balance = null,
        string $currencySymbol = '£',
        ?string $accountUserId = null,
        ?string $accountEmail = null,
    ): string
    {
        $videos = YouTubeVideo::extractFrom($body);
        $text = YouTubeVideo::stripUrls($body);

        $extra = YouTubeVideo::parse($youtubeUrl);
        if ($extra) {
            $videos = array_values(array_filter(
                $videos,
                fn (YouTubeVideo $video) => $video->id !== $extra->id
            ));
            $videos[] = $extra;
        }

        $parts = [];
        if ($text !== '') {
            $parts[] = self::isHtml($text)
                ? $text
                : '<div style="font-family:'.self::FONT.';font-size:16px;line-height:1.55;color:#1a211c">'
                    .self::formatBody($text)
                    .'</div>';
        }

        foreach ($videos as $video) {
            $parts[] = $video->emailEmbedHtml();
        }

        return self::applyDefaultFont(
            StatementHtml::inject(implode('', $parts), $plan, $isStatement, $balance, $currencySymbol, $accountUserId, $accountEmail)
        );
    }

    public static function applyDefaultFont(string $html): string
    {
        $rewritten = preg_replace(
            '/font-family\s*:\s*[^;"]+/i',
            'font-family:'.self::FONT,
            $html
        );

        return is_string($rewritten) ? $rewritten : $html;
    }

    /**
     * Full HTML document for Resend.
     */
    public static function document(
        string $body,
        ?string $youtubeUrl = null,
        ?string $preheader = null,
        ?SubscriptionPlan $plan = null,
        bool $isStatement = false,
        ?int $balance = null,
        string $currencySymbol = '£',
        ?string $accountUserId = null,
        ?string $accountEmail = null,
    ): string
    {
        return view('emails.campaign', [
            'innerHtml' => self::fragment($body, $youtubeUrl, $plan, $isStatement, $balance, $currencySymbol, $accountUserId, $accountEmail),
            'preheader' => $preheader,
        ])->render();
    }

    public static function isHtmlFragment(string $text): bool
    {
        $trimmed = ltrim($text);

        return str_starts_with($trimmed, '<table')
            || str_starts_with($trimmed, '<div')
            || str_starts_with($trimmed, '<!--');
    }

    private static function isHtml(string $text): bool
    {
        return self::isHtmlFragment($text);
    }

    private static function formatBody(string $text): string
    {
        $replacements = [];
        $index = 0;
        $schemes = EmailLink::schemeAlternation();

        $remember = function (string $html) use (&$replacements, &$index): string {
            $token = '%%RICH'.$index.'%%';
            $replacements[$token] = $html;
            $index++;

            return $token;
        };

        $text = preg_replace_callback(
            '/\[!\[([^\]]*)\]\((https?:\/\/[^)\s]+)\)\]\((('.$schemes.'):\/\/[^)\s]+)\)/i',
            function (array $match) use ($remember) {
                $src = EmailImage::normalizeSrc($match[2]);
                if (! $src || ! EmailLink::isAllowed($match[3])) {
                    return $match[0];
                }

                return $remember(EmailImage::html($src, $match[1], $match[3]));
            },
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\((https?:\/\/[^)\s]+)\)/i',
            function (array $match) use ($remember) {
                $src = EmailImage::normalizeSrc($match[2]);
                if (! $src) {
                    return $match[0];
                }

                return $remember(EmailImage::html($src, $match[1]));
            },
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '/\[([^\]]+)\]\((('.$schemes.'):\/\/[^)\s]+)\)/i',
            function (array $match) use ($remember) {
                $url = $match[2];
                if (! EmailLink::isAllowed($url)) {
                    return $match[0];
                }

                return $remember('<a href="'.e($url).'" target="_blank" rel="noopener" style="color:#0f6e56;text-decoration:underline">'.e($match[1]).'</a>');
            },
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '~(?<!\]\()(https?://[^\s<]+\.(?:png|jpe?g|gif|webp|avif)(?:[?#][^\s<]*)?)~i',
            function (array $match) use ($remember) {
                $src = EmailImage::normalizeSrc($match[1]);
                if (! $src || ! EmailImage::looksLikeImageUrl($src)) {
                    return $match[0];
                }

                return $remember(EmailImage::html($src));
            },
            $text
        ) ?? $text;

        $escaped = e($text);
        $linked = preg_replace(
            '~(('.$schemes.')://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener" style="color:#0f6e56;text-decoration:underline">$1</a>',
            $escaped
        ) ?? $escaped;

        return nl2br(strtr($linked, $replacements), false);
    }
}
