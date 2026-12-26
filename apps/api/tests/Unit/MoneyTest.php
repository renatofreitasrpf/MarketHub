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

    public function test_decimal_amounts_are_normalized_and_cash_difference_keeps_its_sign(): void
    {
        $cash = Money::fromDecimal('9.2');
        $expected = Money::fromDecimal('10.05');

        $this->assertSame('9.20', $cash->toDecimal());
        $this->assertSame('-0.85', $cash->signedDifference($expected));
        $this->assertSame('0.85', $expected->signedDifference($cash));
    }

    public function test_subtraction_returns_a_non_negative_amount(): void
    {
        $this->assertSame(
            '3.25',
            Money::fromDecimal('5.00')->minus(Money::fromDecimal('1.75'))->toDecimal(),
        );

        $this->expectException(InvalidArgumentException::class);
        Money::fromDecimal('1.00')->minus(Money::fromDecimal('1.01'));
    }

    public function test_percentage_rounds_half_up_to_cents(): void
    {
        $this->assertSame(
            '1.40',
            Money::fromDecimal('13.98')->percentage(10)->toDecimal(),
        );
    }
}
