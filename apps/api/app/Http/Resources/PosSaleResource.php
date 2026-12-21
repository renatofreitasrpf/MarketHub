<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PosSaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'store_id' => $this->store_id,
            'cash_register_shift_id' => $this->cash_register_shift_id,
            'payment_method' => $this->payment_method->value,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'cash_received' => $this->cash_received,
            'change_due' => $this->change_due,
            'items' => PosSaleItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
        ];
    }
}
