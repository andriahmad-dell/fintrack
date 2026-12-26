<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final readonly class RentalDeposit
{
    public string $amount;
    private string $received;
    private string $refunded;

    /**
     * @param list<RentalDepositMovement> $movements
     */
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $leaseId,
        string $amount,
        public array $movements = [],
        public ?string $notes = null
    ) {
        foreach ([$id, $ownerId, $propertyId, $leaseId] as $identifier) {
            RentalValidation::id($identifier);
        }

        if (!array_is_list($movements)) {
            throw new InvalidArgumentException('Deposit movements must be a list.');
        }

        $this->amount = RentalValidation::positiveAmount($amount);
        $received = Money::fromIdr('0');
        $refunded = Money::fromIdr('0');
        $ids = [];
        $transactionIds = [];

        foreach ($movements as $movement) {
            if (
                !$movement instanceof RentalDepositMovement
                || $movement->ownerId !== $ownerId
                || $movement->propertyId !== $propertyId
                || $movement->depositId !== $id
            ) {
                throw new InvalidArgumentException('A movement must belong to this deposit, owner, and property.');
            }

            if (isset($ids[$movement->id]) || isset($transactionIds[$movement->transactionId])) {
                throw new InvalidArgumentException('A deposit movement or canonical link is duplicated.');
            }

            $ids[$movement->id] = true;
            $transactionIds[$movement->transactionId] = true;
            if ($movement->direction === 'receipt') {
                $received = $received->add(Money::fromIdr($movement->amount));
            } else {
                $refunded = $refunded->add(Money::fromIdr($movement->amount));
            }
        }

        if (
            str_starts_with((string) Money::fromIdr($this->amount)->subtract($received), '-')
            || str_starts_with((string) $received->subtract($refunded), '-')
        ) {
            throw new InvalidArgumentException('Deposit receipts or refunds exceed the available amount.');
        }

        $this->received = (string) $received;
        $this->refunded = (string) $refunded;
    }

    public function receivedAmount(): string
    {
        return $this->received;
    }

    public function refundedAmount(): string
    {
        return $this->refunded;
    }

    public function liabilityAmount(): string
    {
        return (string) Money::fromIdr($this->received)->subtract(Money::fromIdr($this->refunded));
    }

    public function summaryTransactionId(): ?string
    {
        return count($this->movements) === 1 ? $this->movements[0]->transactionId : null;
    }
}
