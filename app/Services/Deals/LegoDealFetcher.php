<?php

namespace App\Services\Deals;

use App\Support\Deals\DiscountCalculator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LegoDealFetcher
{
    public function __construct(private DealRepository $deals) {}

    /**
     * @param  string  $market  Config key: lego (UK) | lego_us (USA)
     * @return array{fetched: int, upserted: int, skipped: int}
     */
    public function fetch(string $market = 'lego'): array
    {
        $retailerKey = $market === 'lego_us' ? 'lego-us' : 'lego';
        $feedKey = $market === 'lego_us' ? 'lego_us' : 'lego';

        $retailer = config("deals.retailers.{$retailerKey}");
        $feed = config("deals.{$feedKey}");

        if (! is_array($retailer) || ! is_array($feed)) {
            throw new RuntimeException("Unknown LEGO market “{$market}”.");
        }

        $url = (string) ($feed['feed_url'] ?? '');
        $apiId = (int) ($retailer['api_id'] ?? 0);
        $slug = (string) ($retailer['slug'] ?? $retailerKey);
        $merchant = (string) ($feed['merchant_name'] ?? 'LEGO');
        $affiliatePrefix = (string) ($feed['affiliate_prefix'] ?? '');
        $requireDiscount = (bool) ($feed['require_discount'] ?? true);

        if ($url === '' || $apiId < 1) {
            throw new RuntimeException("LEGO {$market} feed is not configured.");
        }

        $body = $this->downloadFeed($url, $market);

        $delimiter = substr_count($body, "\t") > substr_count($body, ',') ? "\t" : ',';
        $lines = preg_split("/\r\n|\n|\r/", $body) ?: [];
        $fetched = 0;
        $upserted = 0;
        $skipped = 0;
        $isHeader = true;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $values = str_getcsv($line, $delimiter);
            if ($isHeader) {
                $isHeader = false;
                continue;
            }

            $fetched++;

            if (count($values) < 13) {
                $skipped++;
                continue;
            }

            $productName = trim((string) ($values[1] ?? ''));
            $setNumber = trim((string) ($values[12] ?? ''));
            if ($productName === '' || $setNumber === '') {
                $skipped++;
                continue;
            }

            $stockRaw = strtolower(trim((string) ($values[8] ?? '')));
            $inStock = in_array($stockRaw, ['in stock', 'preorder', 'pending'], true);

            [$listPrice, $currency] = $this->parsePriceCurrency((string) ($values[9] ?? ''));
            [$salePrice] = $this->parsePriceCurrency((string) ($values[10] ?? ''));

            // sale_price vs list can be a real markdown — or just small/large size prices.
            $pricing = DiscountCalculator::resolve($listPrice, $salePrice ?? $listPrice, $productName);

            $productSlug = basename(rtrim((string) ($values[5] ?? ''), '/'));
            $urlOut = $productSlug !== ''
                ? $affiliatePrefix.$productSlug
                : (string) ($values[5] ?? '');

            $saved = $this->deals->upsert([
                'api_id' => $apiId,
                'retailer' => $slug,
                'product_name' => $productName,
                'description' => trim((string) ($values[19] ?? '')) ?: null,
                'set_number' => $setNumber,
                'aw_product_id' => $setNumber,
                'merchant_product_id' => null,
                'merchant_name' => $merchant,
                'merchant_category' => trim((string) ($values[21] ?? '')) ?: null,
                'image_url' => trim((string) ($values[6] ?? '')) ?: null,
                'url' => $urlOut !== '' ? $urlOut : null,
                'currency' => $currency,
                'search_price' => $pricing['search_price'],
                'original_price' => $pricing['original_price'],
                'discount' => $pricing['discount'],
                'in_stock' => $inStock,
                'active' => true,
                'require_discount' => $requireDiscount,
            ]);

            if ($saved === null) {
                $skipped++;
                continue;
            }

            $upserted++;
        }

        $this->deals->touchRetailer($slug);

        return compact('fetched', 'upserted', 'skipped');
    }

    /**
     * Download LEGO feed the same way brick-deals does (curl + retries).
     * Laravel HTTP alone is often blocked by Cloudflare on shared hosting.
     */
    private function downloadFeed(string $url, string $market = 'lego'): string
    {
        $body = $this->downloadWithCurl($url);

        if ($body === null) {
            $body = $this->downloadWithHttp($url);
        }

        $body = $this->maybeGunzip($body);

        $sample = strtolower(substr($body, 0, 2000));
        if (
            str_contains($sample, 'cloudflare')
            || str_contains($sample, 'just a moment')
            || str_contains($sample, 'cf-browser-verification')
            || str_contains($sample, '<html')
            || str_contains($sample, '<!doctype')
        ) {
            throw new RuntimeException(
                "LEGO {$market} feed blocked or returned HTML (often Cloudflare). ".
                'Ensure curl is available on the server, or whitelist the server IP.'
            );
        }

        if (strlen($body) < 200) {
            throw new RuntimeException("LEGO {$market} feed looks empty (".strlen($body).' bytes).');
        }

        return $body;
    }

    private function downloadWithCurl(string $url): ?string
    {
        if (! function_exists('curl_init')) {
            return null;
        }

        $maxRetries = 5;
        $backoff = 2;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 30,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER => [
                    'Accept: text/plain,text/*,*/*',
                    'Accept-Language: en-US,en;q=0.9',
                    'Referer: https://www.lego.com/',
                    'Origin: https://www.lego.com',
                ],
            ]);

            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            curl_close($ch);

            if ($errno === 0 && $status === 200 && is_string($body) && strlen($body) >= 200) {
                return $body;
            }

            if ($attempt < $maxRetries) {
                sleep($backoff);
                $backoff *= 2;
            }
        }

        return null;
    }

    private function downloadWithHttp(string $url): string
    {
        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Accept' => 'text/plain,text/*,*/*',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Referer' => 'https://www.lego.com/',
            'Origin' => 'https://www.lego.com',
        ])
            ->withOptions([
                'version' => 1.1,
                'curl' => [
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                ],
            ])
            ->timeout(300)
            ->retry(3, 2000)
            ->get($url);

        if ($response->failed()) {
            throw new RuntimeException('LEGO feed download failed: HTTP '.$response->status());
        }

        return $response->body();
    }

    private function maybeGunzip(string $body): string
    {
        if (str_starts_with($body, "\x1f\x8b")) {
            $decoded = @gzdecode($body);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return $body;
    }

    /**
     * @return array{0: ?float, 1: ?string}
     */
    private function parsePriceCurrency(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [null, null];
        }

        $parts = preg_split('/\s+/', $raw) ?: [];
        $amount = isset($parts[0]) ? str_replace(',', '.', $parts[0]) : '';
        $currency = $parts[1] ?? null;

        if ($amount === '' || ! is_numeric($amount)) {
            return [null, $currency];
        }

        return [(float) $amount, $currency];
    }
}
