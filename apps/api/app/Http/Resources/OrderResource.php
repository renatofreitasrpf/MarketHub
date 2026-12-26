<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'status' => $this->status->value,
            'fulfillment_method' => $this->fulfillment_method->value,
            'delivery_address' => $this->delivery_address,
            'payment_status' => $this->payment_status->value,
            'payment_method' => $this->payment_method,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'delivery_fee' => $this->delivery_fee,
            'total' => $this->total,
            'coupon_code' => $this->coupon_code,
            'coupon_percent' => $this->coupon_percent,
            'discount_amount' => $this->discount_amount,
            'coupon_minimum_amount' => $this->coupon_minimum_amount,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'status_history' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistories')),
            'created_at' => $this->created_at,
        ];
    }
}
