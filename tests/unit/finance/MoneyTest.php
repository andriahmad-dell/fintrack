<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class MoneyTest extends TestCase
{
    public function testItAddsAndSubtractsWholeIdrExactlyBeyondNativeIntegerRange(): void
    {
        $left = Money::fromIdr('9999999999999999999');
        $right = Money::fromIdr('1');

        self::assertSame('10000000000000000000', (string) $left->add($right));
        self::assertSame('9999999999999999998', (string) $left->subtract($right));
    }

    public function testItKeepsSignedAmountsExact(): void
    {
        self::assertSame('-125', (string) Money::fromIdr('-100')->subtract(Money::fromIdr('25')));
        self::assertSame('25', (string) Money::fromIdr('-100')->add(Money::fromIdr('125')));
    }

    #[DataProvider('percentageRoundingCases')]
    public function testItRoundsPercentageResultsHalfAwayFromZero(
        string $amount,
        string $percentage,
        string $expected
    ): void {
        self::assertSame($expected, (string) Money::fromIdr($amount)->applyPercentage($percentage));
    }

    public static function percentageRoundingCases(): iterable
    {
        yield 'exact whole rupiah' => ['1000', '2.5', '25'];
        yield 'below half rounds down' => ['19', '2.5', '0'];
        yield 'half rounds up' => ['20', '2.5', '1'];
        yield 'negative half rounds away from zero' => ['-20', '2.5', '-1'];
        yield 'maximum supported amount remains exact' => ['99999999999999999999', '100', '99999999999999999999'];
    }

    public function testItRejectsFractionsMalformedAmountsAndOverflow(): void
    {
        foreach (['', '1.5', '1,000', ' 1', '+1', '100000000000000000000'] as $invalid) {
            try {
                Money::fromIdr($invalid);
                self::fail('Invalid IDR amount was accepted: ' . $invalid);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        Money::fromIdr('99999999999999999999')->add(Money::fromIdr('1'));
    }

    public function testItRejectsFloatingPointInputs(): void
    {
        $this->expectException(TypeError::class);
        Money::fromIdr(1.25);
    }

    public function testItRejectsInvalidPercentageValues(): void
    {
        foreach (['-1', '1.123456789', 'NaN', '1,5', ''] as $invalid) {
            try {
                Money::fromIdr('100')->applyPercentage($invalid);
                self::fail('Invalid percentage was accepted: ' . $invalid);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
