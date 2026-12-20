<?php

namespace App\Models;

use App\ValueObjects\InventoryQuantity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['store_product_id', 'on_hand', 'low_stock_threshold'])]
class StoreInventory extends Model
{
    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:3',
            'low_stock_threshold' => 'decimal:3',
        ];
    }

    public function storeProduct(): BelongsTo
    {
        return $this->belongsTo(StoreProduct::class);
    }

    public function isLowStock(): bool
    {
        return InventoryQuantity::from($this->on_hand)
            ->isLessThanOrEqualTo(InventoryQuantity::from($this->low_stock_threshold));
    }
}
