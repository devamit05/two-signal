<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DynamicValue extends Model
{
    protected $fillable = [
        'label',
        'key',
        'source',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('label');
    }

    public function liquid(): string
    {
        return '{{ '.$this->key.' }}';
    }

    public function sourceLiquid(): string
    {
        return '{{ '.$this->source.' }}';
    }
}
