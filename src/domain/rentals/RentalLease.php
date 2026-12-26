<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use InvalidArgumentException;

final readonly class RentalLease
{
    public string $rentAmount;
    public string $paymentFrequency;
    public string $status;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $tenantId,
        public string $startDate,
        public ?string $endDate,
        string $rentAmount,
        string $paymentFrequency,
        string $status,
        public ?string $notes = null
    ) {
        foreach ([$id, $ownerId, $propertyId, $tenantId] as $identifier) {
            RentalValidation::id($identifier);
        }
        RentalValidation::date($startDate);
        if ($endDate !== null) {
            RentalValidation::date($endDate);
            if ($endDate < $startDate) {
                throw new InvalidArgumentException('The lease end cannot precede its start.');
            }
        }

        $this->rentAmount = RentalValidation::positiveAmount($rentAmount);
        $this->paymentFrequency = RentalValidation::requiredText($paymentFrequency, 32);
        $this->status = RentalValidation::requiredText($status, 32);
    }

    public function conflictsWithVacancy(RentalVacancy $vacancy): bool
    {
        return strtolower($this->status) === 'active'
            && $vacancy->ownerId === $this->ownerId
            && $vacancy->propertyId === $this->propertyId
            && $vacancy->overlaps($this->startDate, $this->endDate);
    }
}
