<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'sku', 'name', 'slug', 'description', 'unit', 'image_url', 'is_active'])]
class Product extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function storeProducts(): HasMany
    {
        return $this->hasMany(StoreProduct::class);
    }

    public function scopeListedAt(Builder $query, Store $store): Builder
    {
        return $query
            ->where('products.is_active', true)
            ->whereHas('category', fn (Builder $category) => $category->where('categories.is_active', true))
            ->whereHas('storeProducts', fn (Builder $offer) => $offer
                ->where('store_products.store_id', $store->id)
                ->where('store_products.is_active', true));
    }
}
