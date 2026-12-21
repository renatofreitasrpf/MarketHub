<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashRegisterMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cash_register_shift_id' => $this->cash_register_shift_id,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'reason' => $this->reason,
            'reference' => $this->reference,
            'actor' => [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
