<?php

namespace App\Services\Deals;

use App\Models\Deal;
use App\Models\DealEvent;
use App\Models\DealRetailer;

class DealRepository
{
    /**
     * Upsert a deal and record a deal_event when price/discount changes.
     * Only discounted products are kept — 0% rows are skipped (and removed if previously saved).
     *
     * @param  array<string, mixed>  $attrs
     */
    public function upsert(array $attrs): ?Deal
    {
        $apiId = (int) $attrs['api_id'];
        $productId = (string) $attrs['aw_product_id'];
        $discount = (int) ($attrs['discount'] ?? 0);

        $existing = Deal::query()
            ->where('api_id', $apiId)
            ->where('aw_product_id', $productId)
            ->first();

        $requireDiscount = array_key_exists('require_discount', $attrs)
            ? (bool) $attrs['require_discount']
            : true;
        unset($attrs['require_discount']);

        // Full-price / no markdown — skip unless this retailer keeps full catalog (e.g. LEGO).
        if ($discount <= 0 && $requireDiscount) {
            if ($existing !== null) {
                $this->recordPriceChangeEvent($existing, $existing, $attrs);
                $existing->delete();
            }

            return null;
        }

        $deal = Deal::query()->updateOrCreate(
            [
                'api_id' => $apiId,
                'aw_product_id' => $productId,
            ],
            $attrs
        );

        $this->recordPriceChangeEvent($deal, $existing, $attrs);

        return $deal;
    }

    public function touchRetailer(string $slug): void
    {
        DealRetailer::query()
            ->where('slug', $slug)
            ->update(['last_fetched_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function recordPriceChangeEvent(Deal $deal, ?Deal $previous, array $attrs): void
    {
        $newDiscount = (int) ($attrs['discount'] ?? $deal->discount ?? 0);
        $newPrice = $this->toFloatOrNull($attrs['search_price'] ?? $deal->search_price);
        $minDiscount = (int) config('deals.events.min_discount', 1);
        $trackFirstSeen = (bool) config('deals.events.track_first_seen_sales', true);

        if ($previous === null) {
            // First time we see this product — emit only if it's already on sale.
            if (! $trackFirstSeen || $newDiscount < $minDiscount) {
                return;
            }

            $this->createEvent($deal, 'discount_started', null, null, $newDiscount, $newPrice);

            return;
        }

        $oldDiscount = (int) ($previous->discount ?? 0);
        $oldPrice = $this->toFloatOrNull($previous->search_price);

        $discountChanged = $oldDiscount !== $newDiscount;
        $priceChanged = $this->pricesDiffer($oldPrice, $newPrice);

        if (! $discountChanged && ! $priceChanged) {
            return;
        }

        $event = $this->classifyEvent($oldDiscount, $newDiscount, $discountChanged, $priceChanged);

        // Skip noisy tiny sales unless configured otherwise.
        if (in_array($event, ['discount_started', 'discount_increased'], true) && $newDiscount < $minDiscount) {
            return;
        }

        // price_changed with no meaningful discount: still record if price moved.
        if ($event === 'price_changed' && ! (bool) config('deals.events.track_price_only_changes', true)) {
            return;
        }

        $this->createEvent($deal, $event, $oldDiscount, $oldPrice, $newDiscount, $newPrice);
    }

    private function classifyEvent(
        int $oldDiscount,
        int $newDiscount,
        bool $discountChanged,
        bool $priceChanged,
    ): string {
        if ($discountChanged) {
            if ($oldDiscount <= 0 && $newDiscount > 0) {
                return 'discount_started';
            }
            if ($oldDiscount > 0 && $newDiscount <= 0) {
                return 'discount_ended';
            }
            if ($newDiscount > $oldDiscount) {
                return 'discount_increased';
            }
            if ($newDiscount < $oldDiscount) {
                return 'discount_decreased';
            }
        }

        return 'price_changed';
    }

    private function createEvent(
        Deal $deal,
        string $event,
        ?int $previousDiscount,
        ?float $previousPrice,
        int $discount,
        ?float $searchPrice,
    ): void {
        DealEvent::query()->create([
            'deal_id' => $deal->id,
            'event' => $event,
            'api_id' => $deal->api_id,
            'retailer' => $deal->retailer,
            'set_number' => $deal->set_number,
            'product_name' => $deal->product_name,
            'url' => $deal->url,
            'currency' => $deal->currency,
            'previous_price' => $previousPrice,
            'search_price' => $searchPrice,
            'original_price' => $deal->original_price,
            'previous_discount' => $previousDiscount,
            'discount' => $discount,
            'in_stock' => (bool) $deal->in_stock,
            'detected_at' => now(),
        ]);
    }

    private function toFloatOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 2);
    }

    private function pricesDiffer(?float $a, ?float $b): bool
    {
        if ($a === null && $b === null) {
            return false;
        }

        if ($a === null || $b === null) {
            return true;
        }

        return abs($a - $b) >= 0.01;
    }
}
