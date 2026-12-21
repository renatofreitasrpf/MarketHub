<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreInventoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $inventory = $this->inventory;

        return [
            'store_product_id' => $this->id,
            'product' => [
                'id' => $this->product->id,
                'sku' => $this->product->sku,
                'name' => $this->product->name,
                'unit' => $this->product->unit,
            ],
            'price' => $this->price,
            'on_hand' => $inventory?->on_hand ?? '0.000',
            'low_stock_threshold' => $inventory?->low_stock_threshold ?? '0.000',
            'is_low_stock' => $inventory?->isLowStock() ?? true,
            'updated_at' => $inventory?->updated_at,
        ];
    }
}
