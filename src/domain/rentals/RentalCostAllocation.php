<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

final readonly class RentalCostAllocation
{
    public string $amount;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $costId,
        public string $propertyId,
        string $amount
    ) {
        foreach ([$id, $ownerId, $costId, $propertyId] as $identifier) {
            RentalValidation::id($identifier);
        }

        $this->amount = RentalValidation::positiveAmount($amount);
    }
}
