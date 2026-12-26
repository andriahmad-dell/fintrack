<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use InvalidArgumentException;

final readonly class RentalTenant
{
    public ?string $alias;

    public function __construct(public string $id, public string $ownerId, ?string $alias)
    {
        RentalValidation::id($id);
        RentalValidation::id($ownerId);
        $alias = $alias === null || trim($alias) === '' ? null : RentalValidation::requiredText($alias, 120);
        if (
            $alias !== null
            && (str_contains($alias, '@') || preg_match('/(?:\+?[0-9][ ()\-.]*){7,}/u', $alias) === 1)
        ) {
            throw new InvalidArgumentException('Use a non-identifying alias without contact details.');
        }
        $this->alias = $alias;
    }
}
