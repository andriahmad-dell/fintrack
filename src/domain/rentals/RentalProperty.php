<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use InvalidArgumentException;

final readonly class RentalProperty
{
    public string $name;
    public string $occupancyStatus;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyType,
        string $name,
        string $occupancyStatus,
        public ?string $notes = null
    ) {
        RentalValidation::id($id);
        RentalValidation::id($ownerId);
        if (!in_array($propertyType, ['house', 'apartment'], true)) {
            throw new InvalidArgumentException('A rental property must be a house or apartment.');
        }

        $this->name = RentalValidation::requiredText($name, 120);
        $this->occupancyStatus = RentalValidation::requiredText($occupancyStatus, 32);
    }
}
