<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashRegisterShiftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'cashier_id' => $this->cashier_id,
            'opening_cash' => $this->opening_cash,
            'opened_at' => $this->opened_at,
            'closing_cash' => $this->closing_cash,
            'expected_cash' => $this->expected_cash,
            'cash_difference' => $this->cash_difference,
            'closed_at' => $this->closed_at,
        ];
    }
}
