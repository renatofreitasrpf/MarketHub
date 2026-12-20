<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case Receipt = 'receipt';
    case Sale = 'sale';
    case Adjustment = 'adjustment';
    case Waste = 'waste';
    case Return = 'return';

    public function direction(): int
    {
        return match ($this) {
            self::Receipt, self::Return => 1,
            self::Sale, self::Waste => -1,
            self::Adjustment => 0,
        };
    }

    public function requiresReason(): bool
    {
        return in_array($this, [self::Adjustment, self::Waste], true);
    }
}
