<?php

namespace Tests\Unit;

use App\ValueObjects\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('lineTotalCases')]
    public function test_line_total_rounds_half_up_to_cents(string $price, string $quantity, string $expected): void
    {
        $this->assertSame(
            $expected,
            Money::forUnitPriceAndQuantity($price, $quantity)->toDecimal(),
        );
    }

    public static function lineTotalCases(): array
    {
        return [
            'half cent rounds up' => ['1.00', '0.005', '0.01'],
            'fractional item quantity' => ['1.99', '1.500', '2.99'],
            'less than half a cent rounds down' => ['0.01', '0.001', '0.00'],
        ];
    }

    public function test_sum_rejects_amounts_that_exceed_the_database_range(): void
    {
        $maximum = Money::forUnitPriceAndQuantity('99999999.99', '100');

        $this->expectException(InvalidArgumentException::class);

        $maximum->plus(Money::forUnitPriceAndQuantity('1.00', '1'));
    }
}
