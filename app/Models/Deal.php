<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deal extends Model
{
    protected $fillable = [
        'api_id',
        'retailer',
        'product_name',
        'description',
        'set_number',
        'aw_product_id',
        'merchant_product_id',
        'merchant_name',
        'merchant_category',
        'image_url',
        'url',
        'currency',
        'search_price',
        'original_price',
        'discount',
        'in_stock',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'search_price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'discount' => 'integer',
            'in_stock' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function dealRetailer(): BelongsTo
    {
        return $this->belongsTo(DealRetailer::class, 'api_id', 'api_id');
    }

    public function scopeOnSale(Builder $query): Builder
    {
        return $query->where('discount', '>', 0);
    }

    public function scopeForRetailer(Builder $query, string $slug): Builder
    {
        return $query->where('retailer', $slug);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('in_stock', true);
    }
}
