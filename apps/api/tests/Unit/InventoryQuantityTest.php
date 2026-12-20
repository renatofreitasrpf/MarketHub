<?php

namespace Tests\Unit;

use App\ValueObjects\InventoryQuantity;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class InventoryQuantityTest extends TestCase
{
    public function test_decimal_addition_does_not_accumulate_binary_float_error(): void
    {
        $quantity = InventoryQuantity::from('0.100')
            ->plus(InventoryQuantity::from('0.200'))
            ->plus(InventoryQuantity::from('-0.300'));

        $this->assertSame('0.000', $quantity->toDecimal());
    }

    public function test_it_rejects_quantities_with_more_than_three_decimal_places(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InventoryQuantity::from('1.0001');
    }

    public function test_it_rejects_quantities_outside_the_database_range(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InventoryQuantity::from('1000000000.000');
    }

    public function test_addition_cannot_overflow_the_database_range(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InventoryQuantity::from('999999999.999')
            ->plus(InventoryQuantity::from('0.001'));
    }
}
