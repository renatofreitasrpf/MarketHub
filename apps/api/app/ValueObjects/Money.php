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

    public static function fromDecimal(string $amount): self
    {
        if (! preg_match('/^(?<whole>0|[1-9][0-9]{0,9})(?:\\.(?<fraction>[0-9]{1,2}))?$/D', $amount, $parts)) {
            throw new InvalidArgumentException('Money amounts must be non-negative decimal strings with at most two fractional digits.');
        }

        $minorUnits = ((int) $parts['whole'] * 100)
            + (int) str_pad($parts['fraction'] ?? '', 2, '0');

        if ($minorUnits > self::MAX_MINOR_UNITS) {
            throw new InvalidArgumentException('The amount exceeds the supported range.');
        }

        return new self($minorUnits);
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

    public function percentage(int $percent): self
    {
        if ($percent < 1 || $percent > 100) {
            throw new InvalidArgumentException('Percentage must be between 1 and 100.');
        }

        return new self(intdiv(($this->minorUnits * $percent) + 50, 100));
    }

    public function isLessThan(self $amount): bool
    {
        return $this->minorUnits < $amount->minorUnits;
    }

    public function isZero(): bool
    {
        return $this->minorUnits === 0;
    }

    public function minus(self $amount): self
    {
        if ($this->isLessThan($amount)) {
            throw new InvalidArgumentException('Money amounts cannot be negative.');
        }

        return new self($this->minorUnits - $amount->minorUnits);
    }

    public function signedDifference(self $amount): string
    {
        $difference = $this->minorUnits - $amount->minorUnits;
        $absoluteDifference = abs($difference);
        $sign = $difference < 0 ? '-' : '';

        return $sign.intdiv($absoluteDifference, 100).'.'.str_pad(
            (string) ($absoluteDifference % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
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
