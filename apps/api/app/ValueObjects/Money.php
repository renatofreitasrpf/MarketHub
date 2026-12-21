<?php

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class Money
{
    private const MAX_MINOR_UNITS = 999999999999;

    private function __construct(private int $minorUnits) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function forUnitPriceAndQuantity(string $unitPrice, string $quantity): self
    {
        if (! preg_match('/^(?<whole>0|[1-9][0-9]{0,7})\\.(?<fraction>[0-9]{2})$/D', $unitPrice, $price)) {
            throw new InvalidArgumentException('Prices must be decimal strings with two fractional digits.');
        }

        if (! preg_match('/^(?<whole>0|[1-9][0-9]{0,4})(?:\\.(?<fraction>[0-9]{1,3}))?$/D', $quantity, $amount)) {
            throw new InvalidArgumentException('Order quantities may not exceed 99999.999.');
        }

        $quantityMilliunits = ((int) $amount['whole'] * 1000)
            + (int) str_pad($amount['fraction'] ?? '', 3, '0');

        if ($quantityMilliunits === 0) {
            throw new InvalidArgumentException('Order quantities must be greater than zero.');
        }

        $priceMinorUnits = ((int) $price['whole'] * 100) + (int) $price['fraction'];
        $lineMinorUnits = intdiv(($priceMinorUnits * $quantityMilliunits) + 500, 1000);

        if ($lineMinorUnits > self::MAX_MINOR_UNITS) {
            throw new InvalidArgumentException('The order amount exceeds the supported range.');
        }

        return new self($lineMinorUnits);
    }

    public function plus(self $amount): self
    {
        if ($this->minorUnits > self::MAX_MINOR_UNITS - $amount->minorUnits) {
            throw new InvalidArgumentException('The order amount exceeds the supported range.');
        }

        return new self($this->minorUnits + $amount->minorUnits);
    }

    public function toDecimal(): string
    {
        return intdiv($this->minorUnits, 100).'.'.str_pad(
            (string) ($this->minorUnits % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
    }
}
