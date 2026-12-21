<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_product_id' => $this->store_product_id,
            'product' => [
                'id' => $this->storeProduct->product->id,
                'sku' => $this->storeProduct->product->sku,
                'name' => $this->storeProduct->product->name,
                'unit' => $this->storeProduct->product->unit,
            ],
            'type' => $this->type->value,
            'quantity_delta' => $this->quantity_delta,
            'balance_after' => $this->balance_after,
            'reference' => $this->reference,
            'reason' => $this->reason,
            'user' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
