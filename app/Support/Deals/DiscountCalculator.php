<?php

namespace App\Support\Deals;

class DiscountCalculator
{
    /**
     * Apparel / sized goods where feed "was" vs "now" is often just
     * small-size price vs large-size price — not a real markdown.
     */
    private const SIZE_PRICED_PATTERN = '/\b('
        .'t-?shirts?'
        .'|shirts?'
        .'|hoodies?'
        .'|sweatshirts?'
        .'|jackets?'
        .'|jumpers?'
        .'|coats?'
        .'|parkas?'
        .'|socks?'
        .'|trousers?'
        .'|pants?'
        .'|shorts?'
        .'|leggings?'
        .'|joggers?'
        .'|vests?'
        .'|tank\s*tops?'
        .'|polos?'
        .'|crop(?:ped)?(?:\s*t-?shirts?)?'
        .'|crewnecks?'
        .'|cardigans?'
        .'|blazers?'
        .'|raincoats?'
        .'|windbreakers?'
        .'|overalls?'
        .'|dungarees?'
        .'|rompers?'
        .'|bodysuits?'
        .'|pyjamas?'
        .'|pajamas?'
        .'|nightdresses?'
        .'|dresses?'
        .'|skirts?'
        .'|caps?'
        .'|beanies?'
        .'|hats?'
        .'|rack\s+systems?'
        .'|picture\s+frames?'
        .')\b/i';

    public static function percent(
        mixed $originalPrice,
        mixed $searchPrice,
        ?string $productName = null,
        ?string $size = null,
    ): int {
        if (self::isSizePricedProduct($productName, $size)) {
            return 0;
        }

        $original = (float) $originalPrice;
        $search = (float) $searchPrice;

        if ($original <= 0 || $search <= 0 || $search >= $original) {
            return 0;
        }

        return (int) round((($original - $search) / $original) * 100);
    }

    /**
     * True when the product is sold in sizes and feed low/high prices
     * usually mean a size range, not a sale.
     */
    public static function isSizePricedProduct(?string $productName, ?string $size = null): bool
    {
        if ($size !== null && trim($size) !== '') {
            return true;
        }

        if ($productName === null || trim($productName) === '') {
            return false;
        }

        return (bool) preg_match(self::SIZE_PRICED_PATTERN, $productName);
    }

    /**
     * Resolve display prices + discount, stripping size-range "fake" sales.
     *
     * @return array{search_price: ?float, original_price: ?float, discount: int}
     */
    public static function resolve(
        mixed $originalPrice,
        mixed $searchPrice,
        ?string $productName = null,
        ?string $size = null,
    ): array {
        $original = is_numeric($originalPrice) ? (float) $originalPrice : null;
        $search = is_numeric($searchPrice) ? (float) $searchPrice : null;
        $current = $search ?? $original;

        if (self::isSizePricedProduct($productName, $size)) {
            return [
                'search_price' => $current,
                // Do not treat large-size price as a strikethrough "was".
                'original_price' => null,
                'discount' => 0,
            ];
        }

        return [
            'search_price' => $current,
            'original_price' => $original,
            'discount' => self::percent($original, $current),
        ];
    }
}
