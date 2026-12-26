<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final readonly class RentalCharge
{
    public string $amountDue;
    private string $totalPaid;
    private ?string $latestPaidDate;

    /**
     * @param list<RentalPayment> $payments
     */
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $leaseId,
        public string $dueDate,
        string $amountDue,
        public array $payments = []
    ) {
        foreach ([$id, $ownerId, $propertyId, $leaseId] as $identifier) {
            RentalValidation::id($identifier);
        }

        RentalValidation::date($dueDate);
        if (!array_is_list($payments)) {
            throw new InvalidArgumentException('Rent installments must be a list.');
        }

        $this->amountDue = RentalValidation::positiveAmount($amountDue);
        $total = Money::fromIdr('0');
        $latest = null;
        $ids = [];
        $incomeIds = [];
        $transactionIds = [];

        foreach ($payments as $payment) {
            if (
                !$payment instanceof RentalPayment
                || $payment->ownerId !== $ownerId
                || $payment->propertyId !== $propertyId
                || $payment->chargeId !== $id
            ) {
                throw new InvalidArgumentException('An installment must belong to this charge, owner, and property.');
            }

            if (
                isset($ids[$payment->id])
                || isset($incomeIds[$payment->incomeRecordId])
                || isset($transactionIds[$payment->transactionId])
            ) {
                throw new InvalidArgumentException('An installment or its canonical link is duplicated.');
            }

            $ids[$payment->id] = true;
            $incomeIds[$payment->incomeRecordId] = true;
            $transactionIds[$payment->transactionId] = true;
            $total = $total->add(Money::fromIdr($payment->amount));
            $latest = $latest === null || $payment->receivedDate > $latest ? $payment->receivedDate : $latest;
        }

        if (str_starts_with((string) Money::fromIdr($this->amountDue)->subtract($total), '-')) {
            throw new InvalidArgumentException('An installment cannot exceed outstanding rent.');
        }

        $this->totalPaid = (string) $total;
        $this->latestPaidDate = $latest;
    }

    public function paidAmount(): string
    {
        return $this->totalPaid;
    }

    public function outstandingAmount(): string
    {
        return (string) Money::fromIdr($this->amountDue)->subtract(Money::fromIdr($this->totalPaid));
    }

    public function paidDate(): ?string
    {
        return $this->latestPaidDate;
    }

    public function statusOn(string $date): string
    {
        RentalValidation::date($date);
        $paidOnDate = Money::fromIdr('0');

        foreach ($this->payments as $payment) {
            if ($payment->receivedDate <= $date) {
                $paidOnDate = $paidOnDate->add(Money::fromIdr($payment->amount));
            }
        }

        if ((string) $paidOnDate === $this->amountDue) {
            return 'paid';
        }

        if ($date > $this->dueDate) {
            return 'overdue';
        }

        return (string) $paidOnDate === '0' ? 'unpaid' : 'partial';
    }

    public function summaryIncomeRecordId(): ?string
    {
        return count($this->payments) === 1 ? $this->payments[0]->incomeRecordId : null;
    }

    public function summaryTransactionId(): ?string
    {
        return count($this->payments) === 1 ? $this->payments[0]->transactionId : null;
    }
}
