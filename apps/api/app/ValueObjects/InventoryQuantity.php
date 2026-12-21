<?php

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class InventoryQuantity
{
    private const SCALE = 1000;

    private const MAX_MILLIUNITS = 999999999999;

    private function __construct(private int $milliunits) {}

    public static function from(string|int $value): self
    {
        $value = (string) $value;

        if (! preg_match('/^(?<sign>-?)(?<whole>0|[1-9][0-9]{0,8})(?:\.(?<fraction>[0-9]{1,3}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException('Inventory quantities must have at most three decimal places.');
        }

        $fraction = str_pad($matches['fraction'] ?? '', 3, '0');
        $milliunits = ((int) $matches['whole'] * self::SCALE) + (int) $fraction;

        if ($matches['sign'] === '-') {
            $milliunits *= -1;
        }

        return new self($milliunits);
    }

    public function plus(self $quantity): self
    {
        $sum = $this->milliunits + $quantity->milliunits;

        if (abs($sum) > self::MAX_MILLIUNITS) {
            throw new InvalidArgumentException('Inventory quantity exceeds the supported range.');
        }

        return new self($sum);
    }

    public function isNegative(): bool
    {
        return $this->milliunits < 0;
    }

    public function isZero(): bool
    {
        return $this->milliunits === 0;
    }

    public function isLessThanOrEqualTo(self $quantity): bool
    {
        return $this->milliunits <= $quantity->milliunits;
    }

    public function toDecimal(): string
    {
        $absolute = abs($this->milliunits);
        $sign = $this->milliunits < 0 ? '-' : '';
        $whole = intdiv($absolute, self::SCALE);
        $fraction = str_pad((string) ($absolute % self::SCALE), 3, '0', STR_PAD_LEFT);

        return "{$sign}{$whole}.{$fraction}";
    }
}
