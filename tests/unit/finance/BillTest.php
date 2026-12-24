<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Bill;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BillTest extends TestCase
{
    public function testOneTimeBillKeepsUnpaidFieldsEmptyAndDerivesOverdueStatus(): void
    {
        $bill = $this->unpaidBill();

        self::assertSame('unpaid', $bill->status);
        self::assertSame('overdue', $bill->statusOn('2098-02-01'));
        self::assertNull($bill->paidDate);
        self::assertNull($bill->actualAmount);
        self::assertNull($bill->transactionId);
        self::assertSame('Keep this original note.', $bill->notes);
    }

    public function testSettlementPreservesDueDateAndBillNotesAndStoresActuals(): void
    {
        $bill = $this->unpaidBill()->settle(
            '12500',
            '2098-02-03',
            '19',
            'Bank transfer',
            '91',
            'Synthetic settlement note.'
        );

        self::assertSame('paid', $bill->status);
        self::assertSame('2098-01-31', $bill->dueDate);
        self::assertSame('2098-02-03', $bill->paidDate);
        self::assertSame('12500', $bill->actualAmount);
        self::assertSame('19', $bill->paymentAccountId);
        self::assertSame('Bank transfer', $bill->paymentMethod);
        self::assertSame('91', $bill->transactionId);
        self::assertSame('Keep this original note.', $bill->notes);
        self::assertSame('Synthetic settlement note.', $bill->settlementNotes);
    }

    public function testFutureAndDueTodayBillsAreNotOverdue(): void
    {
        self::assertSame('scheduled', $this->unpaidBill('scheduled')->statusOn('2098-01-30'));
        self::assertSame('unpaid', $this->unpaidBill('scheduled')->statusOn('2098-01-31'));
    }

    public function testItRejectsInvalidSettlementAndInconsistentStoredState(): void
    {
        foreach (['0', '-1', '1.25', '100000000000000000000'] as $amount) {
            try {
                $this->unpaidBill()->settle($amount, '2098-02-03', null, null, '91', null);
                self::fail('An invalid actual amount was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        foreach ([
            ['recurrence' => 'monthly', 'seriesId' => null],
            ['recurrence' => 'one_time', 'seriesId' => '7'],
            ['status' => 'paid'],
            ['dueDate' => '2098-02-30'],
        ] as $changes) {
            try {
                new Bill(
                    id: '4',
                    ownerId: '8',
                    seriesId: $changes['seriesId'] ?? null,
                    name: 'Electricity',
                    category: 'Utilities',
                    recurrence: $changes['recurrence'] ?? 'one_time',
                    status: $changes['status'] ?? 'unpaid',
                    dueDate: $changes['dueDate'] ?? '2098-01-31',
                    paidDate: null,
                    actualAmount: null,
                    paymentAccountId: null,
                    paymentMethod: null,
                    transactionId: null,
                    notes: null
                );
                self::fail('An inconsistent or invalid bill was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function unpaidBill(string $status = 'unpaid'): Bill
    {
        return new Bill(
            id: '4',
            ownerId: '8',
            seriesId: null,
            name: 'Electricity',
            category: 'Utilities',
            recurrence: 'one_time',
            status: $status,
            dueDate: '2098-01-31',
            paidDate: null,
            actualAmount: null,
            paymentAccountId: null,
            paymentMethod: null,
            transactionId: null,
            notes: 'Keep this original note.'
        );
    }
}
