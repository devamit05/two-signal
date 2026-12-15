<?php

namespace App\Support;

class YouTubeVideo
{
    public function __construct(public readonly string $id) {}

    public static function parse(?string $value): ?self
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $value)) {
            return new self($value);
        }

        if (! preg_match('~^https?://~i', $value)) {
            $value = 'https://'.$value;
        }

        $parts = parse_url($value);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $host = strtolower(preg_replace('/^www\./', '', $parts['host']) ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $id = null;

        if ($host === 'youtu.be') {
            $id = explode('/', ltrim($path, '/'))[0] ?? '';
        } elseif (str_contains($host, 'youtube.com') || str_contains($host, 'youtube-nocookie.com')) {
            if (! empty($query['v'])) {
                $id = (string) $query['v'];
            } elseif (preg_match('#/(embed|shorts|live|v)/([a-zA-Z0-9_-]{11})#', $path, $match)) {
                $id = $match[2];
            }
        }

        if (! is_string($id) || ! preg_match('/^[a-zA-Z0-9_-]{11}$/', $id)) {
            return null;
        }

        return new self($id);
    }

    /**
     * @return list<self>
     */
    public static function extractFrom(string $text): array
    {
        preg_match_all('~(?<!\]\()https?://[^\s<]+~i', $text, $matches);

        $videos = [];
        foreach ($matches[0] as $url) {
            $video = self::parse(rtrim($url, '.,);]\'"'));
            if ($video) {
                $videos[$video->id] = $video;
            }
        }

        return array_values($videos);
    }

    public static function stripUrls(string $text): string
    {
        $stripped = preg_replace_callback('~(?<!\]\()https?://[^\s<]+~i', function (array $match) {
            $url = rtrim($match[0], '.,);]\'"');

            return self::parse($url) ? '' : $match[0];
        }, $text) ?? $text;

        $stripped = preg_replace("/[ \t]+\n/", "\n", $stripped) ?? $stripped;
        $stripped = preg_replace("/\n{3,}/", "\n\n", $stripped) ?? $stripped;

        return trim($stripped);
    }

    public function watchUrl(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->id;
    }

    public function thumbnailUrl(): string
    {
        return 'https://img.youtube.com/vi/'.$this->id.'/hqdefault.jpg';
    }

    public function emailEmbedHtml(string $alt = 'Watch on YouTube'): string
    {
        $watch = e($this->watchUrl());
        $thumb = e($this->thumbnailUrl());
        $alt = e($alt);

        return <<<HTML
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0 8px;max-width:560px">
  <tr>
    <td align="center" style="background:#111;border-radius:8px;overflow:hidden">
      <a href="{$watch}" target="_blank" rel="noopener" style="display:block;text-decoration:none">
        <img src="{$thumb}" alt="{$alt}" width="560" style="display:block;width:100%;max-width:560px;height:auto;border:0;background:#111">
      </a>
    </td>
  </tr>
  <tr>
    <td style="padding:10px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.4;color:#0f6e56">
      <a href="{$watch}" target="_blank" rel="noopener" style="color:#0f6e56;font-weight:700;text-decoration:none">&#9654; Watch on YouTube</a>
    </td>
  </tr>
</table>
HTML;
    }
}
