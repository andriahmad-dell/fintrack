<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

final readonly class RentalPayment
{
    public string $amount;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $chargeId,
        string $amount,
        public string $receivedDate,
        public string $incomeRecordId,
        public string $transactionId
    ) {
        foreach ([$id, $ownerId, $propertyId, $chargeId, $incomeRecordId, $transactionId] as $identifier) {
            RentalValidation::id($identifier);
        }

        RentalValidation::date($receivedDate);
        $this->amount = RentalValidation::positiveAmount($amount);
    }
}
