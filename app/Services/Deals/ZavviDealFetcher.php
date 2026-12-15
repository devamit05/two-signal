<?php

namespace App\Services\Deals;

use App\Support\Deals\DiscountCalculator;
use App\Support\Deals\SetNumberExtractor;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ZavviDealFetcher
{
    public function __construct(private DealRepository $deals) {}

    /**
     * @return array{fetched: int, upserted: int, skipped: int}
     */
    public function fetch(): array
    {
        $apiKey = trim((string) config('deals.zavvi.api_key'));
        if ($apiKey === '') {
            throw new RuntimeException('Set AWIN_API_KEY in .env for Zavvi.');
        }

        $feedId = trim((string) config('deals.zavvi.feed_id'));
        $brandIds = trim((string) config('deals.zavvi.brand_ids'));
        $apiId = (int) config('deals.retailers.zavvi.api_id');
        $slug = (string) config('deals.retailers.zavvi.slug');
        $mid = trim((string) config('deals.zavvi.awin_mid'));
        $affId = trim((string) config('deals.zavvi.affiliate_id'));
        $clickRef = trim((string) config('deals.zavvi.click_ref'));

        $columns = implode(',', [
            'aw_deep_link', 'product_name', 'aw_product_id', 'merchant_product_id',
            'merchant_image_url', 'description', 'merchant_category', 'search_price',
            'merchant_name', 'merchant_id', 'category_name', 'aw_image_url', 'currency',
            'merchant_deep_link', 'rrp_price', 'saving', 'savings_percent', 'in_stock',
        ]);

        $url = sprintf(
            'https://productdata.awin.com/datafeed/download/apikey/%s/language/en/fid/%s/bid/%s/columns/%s/format/csv/delimiter/%%2C/compression/none/adultcontent/1/',
            rawurlencode($apiKey),
            rawurlencode($feedId),
            $brandIds,
            $columns
        );

        $response = Http::timeout(300)
            ->withOptions(['verify' => false])
            ->get($url);

        if ($response->failed()) {
            throw new RuntimeException('Zavvi Awin feed download failed: HTTP '.$response->status());
        }

        $body = $response->body();
        if (strlen($body) < 50) {
            throw new RuntimeException('Zavvi feed looks empty.');
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Could not open temp stream for Zavvi CSV.');
        }
        fwrite($handle, $body);
        rewind($handle);

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            throw new RuntimeException('Zavvi CSV has no header.');
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        $fetched = 0;
        $upserted = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $fetched++;

            if (count($row) < count($header)) {
                $row = array_pad($row, count($header), '');
            }

            $item = [];
            foreach ($header as $i => $key) {
                $item[$key] = $row[$i] ?? '';
            }

            $productName = trim((string) ($item['product_name'] ?? ''));
            $productId = trim((string) ($item['aw_product_id'] ?? ''));
            $searchPrice = $item['search_price'] ?? '';

            if ($productName === '' || $productId === '' || $searchPrice === '' || ! is_numeric($searchPrice)) {
                $skipped++;
                continue;
            }

            $description = (string) ($item['description'] ?? '');
            $rrp = $item['rrp_price'] ?? '';
            $savingsPercent = $item['savings_percent'] ?? '';

            $pricing = DiscountCalculator::resolve(
                is_numeric($rrp) ? $rrp : null,
                $searchPrice,
                $productName,
            );

            // Trust Awin savings_percent only for non size-priced products.
            if (
                ! DiscountCalculator::isSizePricedProduct($productName)
                && $savingsPercent !== ''
                && is_numeric($savingsPercent)
            ) {
                $pricing['discount'] = max(0, (int) round((float) $savingsPercent));
                $pricing['original_price'] = is_numeric($rrp) ? (float) $rrp : $pricing['original_price'];
            }

            $deepLink = trim((string) ($item['merchant_deep_link'] ?? ''));
            if ($deepLink !== '') {
                $deepLink = explode('?', $deepLink)[0];
                $deepLink = "https://www.awin1.com/cread.php?awinmid={$mid}&awinaffid={$affId}&ued={$deepLink}&clickref={$clickRef}";
            }

            $image = trim((string) ($item['merchant_image_url'] ?? $item['aw_image_url'] ?? ''));

            $saved = $this->deals->upsert([
                'api_id' => $apiId,
                'retailer' => $slug,
                'product_name' => $productName,
                'description' => $description !== '' ? $description : null,
                'set_number' => SetNumberExtractor::extract($productName, $description),
                'aw_product_id' => $productId,
                'merchant_product_id' => trim((string) ($item['merchant_product_id'] ?? '')) ?: null,
                'merchant_name' => trim((string) ($item['merchant_name'] ?? 'Zavvi')) ?: 'Zavvi',
                'merchant_category' => trim((string) ($item['merchant_category'] ?? '')) ?: null,
                'image_url' => $image !== '' ? $image : null,
                'url' => $deepLink !== '' ? $deepLink : null,
                'currency' => trim((string) ($item['currency'] ?? '')) ?: null,
                'search_price' => $pricing['search_price'],
                'original_price' => $pricing['original_price'],
                'discount' => $pricing['discount'],
                'in_stock' => filter_var($item['in_stock'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    || in_array(strtolower((string) ($item['in_stock'] ?? '')), ['1', 'true', 'yes', 'y'], true),
                'active' => true,
            ]);

            if ($saved === null) {
                $skipped++;
                continue;
            }

            $upserted++;
        }

        fclose($handle);
        $this->deals->touchRetailer($slug);

        return compact('fetched', 'upserted', 'skipped');
    }
}
