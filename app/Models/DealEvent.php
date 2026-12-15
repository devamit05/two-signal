<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealEvent extends Model
{
    protected $fillable = [
        'deal_id',
        'event',
        'api_id',
        'retailer',
        'set_number',
        'product_name',
        'url',
        'currency',
        'previous_price',
        'search_price',
        'original_price',
        'previous_discount',
        'discount',
        'in_stock',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_price' => 'decimal:2',
            'search_price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'previous_discount' => 'integer',
            'discount' => 'integer',
            'in_stock' => 'boolean',
            'detected_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function scopeSince(Builder $query, $since): Builder
    {
        return $query->where('detected_at', '>=', $since);
    }

    public function scopeRetailer(Builder $query, string $slug): Builder
    {
        return $query->where('retailer', $slug);
    }

    public function scopeMinDiscount(Builder $query, int $min): Builder
    {
        return $query->where('discount', '>=', $min);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'retailer' => $this->retailer,
            'set_number' => $this->set_number,
            'product_name' => $this->product_name,
            'url' => $this->url,
            'currency' => $this->currency,
            'previous_price' => $this->money($this->previous_price),
            'search_price' => $this->money($this->search_price),
            'original_price' => $this->money($this->original_price),
            'previous_discount' => $this->previous_discount,
            'discount' => $this->discount,
            'discount_amount' => $this->discountAmount(),
            'in_stock' => $this->in_stock,
            'detected_at' => $this->detected_at?->toIso8601String(),
        ];
    }

    public function discountAmount(): ?float
    {
        if ($this->original_price === null || $this->search_price === null) {
            return null;
        }

        $original = (float) $this->original_price;
        $search = (float) $this->search_price;

        if ($original <= 0 || $search >= $original) {
            return null;
        }

        return round($original - $search, 2);
    }

    /**
     * Prefill values for Compose email.
     *
     * @return array{name: string, subject: string, body: string, from_name: string}
     */
    public function emailDraft(): array
    {
        $retailerLabel = match ($this->retailer) {
            'john-lewis' => 'John Lewis',
            'zavvi' => 'Zavvi',
            'lego' => 'LEGO.com (UK)',
            'lego-us' => 'LEGO.com (USA)',
            default => $this->retailer,
        };

        $set = $this->set_number ?: 'this set';
        $currency = $this->currency ?: ($this->retailer === 'lego-us' ? 'USD' : 'GBP');
        $currencySymbol = match (strtoupper((string) $currency)) {
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            default => $currency.' ',
        };
        $price = $this->search_price !== null ? number_format((float) $this->search_price, 2) : null;
        $was = $this->original_price !== null ? number_format((float) $this->original_price, 2) : null;
        $off = $this->discountAmount();
        $discount = (int) $this->discount;

        $subject = $discount > 0
            ? "{$discount}% off LEGO {$set} at {$retailerLabel}"
            : "Price update: LEGO {$set} at {$retailerLabel}";

        $lines = [
            "Hi,",
            '',
            $discount > 0
                ? "{$this->product_name} is currently {$discount}% off at {$retailerLabel}."
                : "There's a price update for {$this->product_name} at {$retailerLabel}.",
        ];

        if ($price !== null) {
            $priceLine = "Now: {$currencySymbol}{$price}";
            if ($was !== null && $was !== $price) {
                $priceLine .= " (was {$currencySymbol}{$was}";
                if ($off !== null) {
                    $priceLine .= ", save {$currencySymbol}".number_format($off, 2);
                }
                $priceLine .= ')';
            }
            $lines[] = $priceLine;
        }

        if ($this->url) {
            $lines[] = '';
            $lines[] = 'View the deal:';
            $lines[] = $this->url;
        }

        $lines[] = '';
        $lines[] = 'Happy building!';

        return [
            'name' => "Deal alert · {$retailerLabel} · {$set}".($discount > 0 ? " · {$discount}%" : ''),
            'subject' => $subject,
            'body' => implode("\n", $lines),
            'from_name' => 'BrickSearch',
        ];
    }

    private function money(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }
}
