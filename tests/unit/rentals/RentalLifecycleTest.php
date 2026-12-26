<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalCharge;
use FinTrack\Domain\Rentals\RentalCost;
use FinTrack\Domain\Rentals\RentalDeposit;
use FinTrack\Domain\Rentals\RentalDepositMovement;
use FinTrack\Domain\Rentals\RentalPayment;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RentalLifecycleTest extends TestCase
{
    public function testInstallmentsPreserveDatesAndOnlySinglePaymentHasSummaryLinks(): void
    {
        $first = new RentalPayment('1', '42', '7', '9', '600', '2026-03-31', '21', '31');
        $second = new RentalPayment('2', '42', '7', '9', '400', '2026-04-04', '22', '32');
        $partial = new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [$first]);

        self::assertSame('600', $partial->paidAmount());
        self::assertSame('400', $partial->outstandingAmount());
        self::assertSame('2026-03-31', $partial->paidDate());
        self::assertSame('overdue', $partial->statusOn('2026-04-01'));
        self::assertSame('21', $partial->summaryIncomeRecordId());
        self::assertSame('31', $partial->summaryTransactionId());

        $paid = new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [$second, $first]);
        self::assertSame('1000', $paid->paidAmount());
        self::assertSame('0', $paid->outstandingAmount());
        self::assertSame('2026-04-04', $paid->paidDate());
        self::assertSame('paid', $paid->statusOn('2026-04-05'));
        self::assertSame('overdue', $paid->statusOn('2026-04-01'));
        self::assertNull($paid->summaryIncomeRecordId());
        self::assertNull($paid->summaryTransactionId());
        self::assertSame('2026-03-31', $first->receivedDate);
        self::assertSame('2026-04-04', $second->receivedDate);
    }

    public function testRejectsOverpaymentAndForeignPayment(): void
    {
        foreach ([
            new RentalPayment('1', '42', '7', '9', '1001', '2026-03-01', '21', '31'),
            new RentalPayment('2', '43', '7', '9', '100', '2026-03-01', '22', '32'),
            new RentalPayment('3', '42', '8', '9', '100', '2026-03-01', '23', '33'),
            new RentalPayment('4', '42', '7', '10', '100', '2026-03-01', '24', '34'),
        ] as $payment) {
            try {
                new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [$payment]);
                self::fail('Invalid installment was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsDuplicatePaymentOrCanonicalLink(): void
    {
        $first = new RentalPayment('1', '42', '7', '9', '100', '2026-03-01', '21', '31');

        foreach ([
            $first,
            new RentalPayment('2', '42', '7', '9', '100', '2026-03-02', '21', '32'),
            new RentalPayment('3', '42', '7', '9', '100', '2026-03-02', '22', '31'),
        ] as $duplicate) {
            try {
                new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000', [$first, $duplicate]);
                self::fail('Duplicate installment or link was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

    }

    public function testDepositReceiptsAndRefundsRemainDistinctAndHaveSingleLinkSummary(): void
    {
        $receipt = new RentalDepositMovement('1', '42', '7', '5', 'receipt', '1000', '2026-03-01', '31');
        $refund = new RentalDepositMovement('2', '42', '7', '5', 'refund', '400', '2026-04-02', '32');
        $deposit = new RentalDeposit('5', '42', '7', '8', '1000', [$receipt, $refund]);

        self::assertSame('1000', $deposit->receivedAmount());
        self::assertSame('400', $deposit->refundedAmount());
        self::assertSame('600', $deposit->liabilityAmount());
        self::assertNull($deposit->summaryTransactionId());
        self::assertSame('31', (new RentalDeposit('5', '42', '7', '8', '1000', [$receipt]))->summaryTransactionId());
    }

    public function testRejectsExcessRefundAndForeignDepositMovement(): void
    {
        $receipt = new RentalDepositMovement('1', '42', '7', '5', 'receipt', '1000', '2026-03-01', '31');

        foreach ([
            new RentalDepositMovement('2', '42', '7', '5', 'refund', '1001', '2026-04-01', '32'),
            new RentalDepositMovement('3', '43', '7', '5', 'refund', '100', '2026-04-01', '33'),
        ] as $invalid) {
            try {
                new RentalDeposit('5', '42', '7', '8', '1000', [$receipt, $invalid]);
                self::fail('Invalid deposit movement was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testCostKeepsIncurredAndPaidDatesSeparate(): void
    {
        $cost = new RentalCost('1', '42', '7', 'Repairs', '150', '2026-03-31', '2026-04-02', '31', null);

        self::assertSame('2026-03-31', $cost->incurredDate);
        self::assertSame('2026-04-02', $cost->paidDate);
    }
}
