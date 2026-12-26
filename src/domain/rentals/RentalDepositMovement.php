<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use InvalidArgumentException;

final readonly class RentalDepositMovement
{
    public string $amount;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $depositId,
        public string $direction,
        string $amount,
        public string $date,
        public string $transactionId
    ) {
        foreach ([$id, $ownerId, $propertyId, $depositId, $transactionId] as $identifier) {
            RentalValidation::id($identifier);
        }

        if (!in_array($direction, ['receipt', 'refund'], true)) {
            throw new InvalidArgumentException('A deposit movement must be a receipt or refund.');
        }

        RentalValidation::date($date);
        $this->amount = RentalValidation::positiveAmount($amount);
    }
}
