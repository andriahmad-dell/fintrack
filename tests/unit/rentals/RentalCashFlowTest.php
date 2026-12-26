<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalCashFlow;
use FinTrack\Domain\Rentals\RentalCharge;
use FinTrack\Domain\Rentals\RentalCost;
use FinTrack\Domain\Rentals\RentalCostAllocation;
use FinTrack\Domain\Rentals\RentalPayment;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RentalCashFlowTest extends TestCase
{
    public function testSharedCostAllocatesOnlyExplicitSharesAndLeavesRemainderOutsideRentals(): void
    {
        $cost = new RentalCost('1', '42', '7', 'Repairs', '1000', '2026-03-31', '2026-04-02', '34', '5', null, [
            new RentalCostAllocation('1', '42', '1', '7', '150'),
            new RentalCostAllocation('2', '42', '1', '8', '250'),
        ]);
        $report = RentalCashFlow::forPeriod('42', ['7', '8'], [], [$cost], '2026-04-01', '2026-04-30');

        self::assertSame('150', $report['properties']['7']['costs']);
        self::assertSame('250', $report['properties']['8']['costs']);
        self::assertSame('400', $report['combined']['costs']);
        self::assertSame('-400', $report['combined']['net_cash_flow']);
        $apartment = RentalCashFlow::forPeriod('42', ['8'], [], [$cost], '2026-04-01', '2026-04-30');
        self::assertSame('250', $apartment['combined']['costs']);
    }

    public function testSharedCostRejectsOverAllocation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RentalCost('1', '42', '7', 'Repairs', '1000', '2026-03-31', '2026-04-02', '34', null, null, [
            new RentalCostAllocation('1', '42', '1', '7', '600'),
            new RentalCostAllocation('2', '42', '1', '8', '401'),
        ]);
    }

    public function testSeparatesPropertiesAndUsesMovementDatesForPeriodCashFlow(): void
    {
        $charges = [
            new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [
                new RentalPayment('1', '42', '7', '9', '600', '2026-03-31', '21', '31'),
                new RentalPayment('2', '42', '7', '9', '400', '2026-04-04', '22', '32'),
            ]),
            new RentalCharge('10', '42', '8', '9', '2026-04-01', '700', [
                new RentalPayment('3', '42', '8', '10', '700', '2026-04-30', '23', '33'),
            ]),
        ];
        $costs = [
            new RentalCost('1', '42', '7', 'Repairs', '150', '2026-03-31', '2026-04-02', '34', null),
            new RentalCost('2', '42', '8', 'Repairs', '200', '2026-04-30', null, null, null),
        ];
        $result = RentalCashFlow::forPeriod('42', ['7', '8'], $charges, $costs, '2026-04-01', '2026-04-30');

        self::assertSame(['rent_received' => '400', 'costs' => '150', 'net_cash_flow' => '250'], $result['properties']['7']);
        self::assertSame(['rent_received' => '700', 'costs' => '0', 'net_cash_flow' => '700'], $result['properties']['8']);
        self::assertSame(['rent_received' => '1100', 'costs' => '150', 'net_cash_flow' => '950'], $result['combined']);
    }

    public function testRejectsDuplicateCashMovementAndForeignRecords(): void
    {
        $charge = new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [
            new RentalPayment('1', '42', '7', '9', '600', '2026-03-31', '21', '31'),
        ]);
        $duplicate = new RentalCost('1', '42', '7', 'Repairs', '600', '2026-03-31', '2026-03-31', '31', null);

        try {
            RentalCashFlow::forPeriod('42', ['7'], [$charge], [$duplicate], '2026-03-01', '2026-03-31');
            self::fail('Duplicate movement was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        RentalCashFlow::forPeriod('43', ['7'], [$charge], [], '2026-03-01', '2026-03-31');
    }
}
