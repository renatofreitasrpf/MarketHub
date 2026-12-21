<?php

namespace App\Models;

use App\Enums\CashRegisterMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'cash_register_shift_id',
    'actor_id',
    'type',
    'amount',
    'reason',
    'reference',
])]
class CashRegisterMovement extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CashRegisterMovementType::class,
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Cash register movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Cash register movements are append-only.'));
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashRegisterShift::class, 'cash_register_shift_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
