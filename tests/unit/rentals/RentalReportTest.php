<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalService;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class RentalReportTest extends TestCase
{
    public function testCancelledUnpaidChargeRemainsVisibleButDoesNotCountAsDue(): void
    {
        $rows = $this->rows();
        $rows['charges'][1]['status'] = 'cancelled';
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->willReturn($rows);
        $report = (new RentalService($repository))->report('42', '2026-04-01', '2026-04-30');
        self::assertSame('cancelled', $report['properties']['8']['charges'][0]['status']);
        self::assertSame('0', $report['properties']['8']['rent_due']);
        self::assertSame('0', $report['properties']['8']['rent_outstanding']);
        self::assertSame('250', $report['properties']['8']['costs']);
    }

    public function testCancelledUnpaidCostDoesNotAffectRentalCashFlow(): void
    {
        $rows = $this->rows();
        $rows['costs'][0]['record_status'] = 'cancelled';
        $rows['costs'][0]['paid_date'] = null;
        $rows['costs'][0]['transaction_id'] = null;
        $rows['allocations'] = [];
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->willReturn($rows);
        $report = (new RentalService($repository))->report('42', '2026-04-01', '2026-04-30');
        self::assertSame('0', $report['combined']['costs']);
        self::assertSame('400', $report['combined']['rent_received']);
        self::assertSame('400', $report['combined']['net_cash_flow']);
        self::assertSame('600', $report['combined']['deposits_held']);
    }

    public function testPeriodReportSeparatesPropertiesAndSharedCosts(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->with('42')->willReturn($this->rows());
        $service = new RentalService($repository);

        $report = $service->report('42', '2026-04-01', '2026-04-30');

        self::assertSame('400', $report['properties']['7']['rent_received']);
        self::assertSame('150', $report['properties']['7']['costs']);
        self::assertSame('250', $report['properties']['7']['net_cash_flow']);
        self::assertSame('600', $report['properties']['7']['deposits_held']);
        self::assertSame('700', $report['properties']['8']['rent_due']);
        self::assertSame('700', $report['properties']['8']['rent_outstanding']);
        self::assertSame('paid', $report['properties']['7']['charges'][0]['status']);
        self::assertSame('overdue', $report['properties']['8']['charges'][0]['status']);
        self::assertSame('250', $report['properties']['8']['costs']);
        self::assertSame('400', $report['combined']['rent_received']);
        self::assertSame('400', $report['combined']['costs']);
        self::assertSame('0', $report['combined']['net_cash_flow']);
        self::assertSame('600', $report['combined']['deposits_held']);
        self::assertSame('700', $report['combined']['rent_outstanding']);

        $apartment = $service->report('42', '2026-04-01', '2026-04-30', '8');
        self::assertCount(1, $apartment['properties']);
        self::assertSame('250', $apartment['combined']['costs']);
        self::assertSame('0', $apartment['combined']['rent_received']);
    }

    public function testForeignPropertyIsNotDisclosed(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->willReturn($this->rows());
        $this->expectException(HttpException::class);
        (new RentalService($repository))->report('42', '2026-04-01', '2026-04-30', '99');
    }

    public function testFuturePaymentsAndRefundsDoNotChangeAnEarlierReport(): void
    {
        $rows = $this->rows();
        $rows['payments'][1]['movement_date'] = '2026-05-01';
        $rows['deposit_movements'][1]['movement_date'] = '2026-05-01';
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->willReturn($rows);

        $report = (new RentalService($repository))->report('42', '2026-04-01', '2026-04-30');

        self::assertSame('0', $report['properties']['7']['rent_received']);
        self::assertSame('400', $report['properties']['7']['rent_outstanding']);
        self::assertSame('overdue', $report['properties']['7']['charges'][0]['status']);
        self::assertSame('400', $report['properties']['7']['charges'][0]['outstanding_amount']);
        self::assertSame('1000', $report['properties']['7']['deposits_held']);
    }

    /** @return array<string, list<array<string, string|null>>> */
    private function rows(): array
    {
        return [
            'properties' => [
                ['id' => '7', 'owner_id' => '42', 'property_type' => 'house', 'name' => 'House', 'occupancy_status' => 'occupied', 'notes' => null],
                ['id' => '8', 'owner_id' => '42', 'property_type' => 'apartment', 'name' => 'Apartment', 'occupancy_status' => 'vacant', 'notes' => null],
            ],
            'leases' => [], 'vacancies' => [],
            'charges' => [
                ['id' => '9', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '3', 'due_date' => '2026-03-01', 'amount_due' => '1000', 'status' => 'unpaid'],
                ['id' => '10', 'owner_id' => '42', 'property_id' => '8', 'lease_id' => '4', 'due_date' => '2026-04-01', 'amount_due' => '700', 'status' => 'unpaid'],
            ],
            'payments' => [
                ['id' => '1', 'owner_id' => '42', 'property_id' => '7', 'charge_id' => '9', 'amount' => '600', 'movement_date' => '2026-03-31', 'income_record_id' => '21', 'transaction_id' => '31'],
                ['id' => '2', 'owner_id' => '42', 'property_id' => '7', 'charge_id' => '9', 'amount' => '400', 'movement_date' => '2026-04-04', 'income_record_id' => '22', 'transaction_id' => '32'],
            ],
            'deposits' => [
                ['id' => '5', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '3', 'amount' => '1000', 'notes' => null],
            ],
            'deposit_movements' => [
                ['id' => '3', 'owner_id' => '42', 'property_id' => '7', 'deposit_id' => '5', 'kind' => 'deposit_receipt', 'amount' => '1000', 'movement_date' => '2026-03-31', 'transaction_id' => '33'],
                ['id' => '4', 'owner_id' => '42', 'property_id' => '7', 'deposit_id' => '5', 'kind' => 'deposit_refund', 'amount' => '400', 'movement_date' => '2026-04-05', 'transaction_id' => '34'],
            ],
            'costs' => [
                ['id' => '1', 'owner_id' => '42', 'property_id' => '7', 'category' => 'Repairs', 'amount' => '1000', 'incurred_date' => '2026-03-31', 'paid_date' => '2026-04-06', 'transaction_id' => '35', 'bill_id' => null, 'notes' => null, 'record_status' => 'active'],
            ],
            'allocations' => [
                ['id' => '1', 'owner_id' => '42', 'cost_id' => '1', 'property_id' => '7', 'amount' => '150'],
                ['id' => '2', 'owner_id' => '42', 'cost_id' => '1', 'property_id' => '8', 'amount' => '250'],
            ],
        ];
    }
}
