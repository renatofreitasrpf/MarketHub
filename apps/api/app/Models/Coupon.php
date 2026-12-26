<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'code',
    'percent',
    'minimum_amount',
    'is_active',
])]
class Coupon extends Model
{
    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'minimum_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
