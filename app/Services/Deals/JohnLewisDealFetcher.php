<?php

namespace App\Services\Deals;

use App\Support\Deals\DiscountCalculator;
use App\Support\Deals\SetNumberExtractor;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class JohnLewisDealFetcher
{
    public function __construct(private DealRepository $deals) {}

    /**
     * @return array{fetched: int, upserted: int, skipped: int}
     */
    public function fetch(): array
    {
        $sid = trim((string) config('deals.john_lewis.account_sid'));
        $token = trim((string) config('deals.john_lewis.auth_token'));
        $catalogId = trim((string) config('deals.john_lewis.catalog_id'));
        $pageSize = (int) config('deals.john_lewis.page_size', 10000);

        if ($sid === '' || $token === '') {
            throw new RuntimeException('Set IMPACT_ACCOUNT_SID and IMPACT_AUTH_TOKEN in .env for John Lewis.');
        }

        $apiId = (int) config('deals.retailers.john-lewis.api_id');
        $slug = (string) config('deals.retailers.john-lewis.slug');

        $url = sprintf(
            'https://api.impact.com/Mediapartners/%s/Catalogs/%s/Items?Query=%s&PageSize=%d',
            rawurlencode($sid),
            rawurlencode($catalogId),
            rawurlencode("Description~'lego'ORName~'lego'"),
            $pageSize
        );

        $response = Http::withBasicAuth($sid, $token)
            ->acceptJson()
            ->timeout(120)
            ->get($url);

        if ($response->failed()) {
            throw new RuntimeException('John Lewis Impact API failed: HTTP '.$response->status().' '.$response->body());
        }

        $payload = $response->json();
        $items = is_array($payload['Items'] ?? null) ? $payload['Items'] : [];

        $fetched = 0;
        $upserted = 0;
        $skipped = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                $skipped++;
                continue;
            }

            $fetched++;

            $productName = trim((string) ($item['Name'] ?? ''));
            $productId = trim((string) ($item['CatalogItemId'] ?? ''));
            if ($productName === '' || $productId === '') {
                $skipped++;
                continue;
            }

            $description = (string) ($item['Description'] ?? '');
            // Use CurrentPrice (not Numeric2): Numeric2 is often a size/"from" price
            // and was producing fake % off when OriginalPrice is just the large size.
            $searchPrice = $item['CurrentPrice'] ?? null;
            $originalPrice = $item['OriginalPrice'] ?? null;
            $size = isset($item['Size']) ? trim((string) $item['Size']) : '';
            $pricing = DiscountCalculator::resolve($originalPrice, $searchPrice, $productName, $size !== '' ? $size : null);

            $stockRaw = (string) ($item['StockAvailability'] ?? '');
            $inStock = in_array(strtolower($stockRaw), ['instock', 'in stock'], true);

            $saved = $this->deals->upsert([
                'api_id' => $apiId,
                'retailer' => $slug,
                'product_name' => $productName,
                'description' => $description !== '' ? $description : null,
                'set_number' => SetNumberExtractor::extract($productName, $description),
                'aw_product_id' => $productId,
                'merchant_product_id' => null,
                'merchant_name' => trim((string) ($item['CampaignName'] ?? 'John Lewis & Partners')) ?: 'John Lewis & Partners',
                'merchant_category' => trim((string) ($item['Category'] ?? '')) ?: null,
                'image_url' => trim((string) ($item['ImageUrl'] ?? '')) ?: null,
                'url' => trim((string) ($item['Url'] ?? '')) ?: null,
                'currency' => trim((string) ($item['Currency'] ?? '')) ?: null,
                'search_price' => $pricing['search_price'],
                'original_price' => $pricing['original_price'],
                'discount' => $pricing['discount'],
                'in_stock' => $inStock,
                'active' => true,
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
}
