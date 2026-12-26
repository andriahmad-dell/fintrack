<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final readonly class RentalCost
{
    public string $amount;
    public string $category;

    /**
     * @param list<RentalCostAllocation> $allocations
     */
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        string $category,
        string $amount,
        public string $incurredDate,
        public ?string $paidDate,
        public ?string $transactionId,
        public ?string $billId,
        public ?string $notes = null,
        public array $allocations = []
    ) {
        foreach ([$id, $ownerId, $propertyId] as $identifier) {
            RentalValidation::id($identifier);
        }

        foreach ([$transactionId, $billId] as $identifier) {
            if ($identifier !== null) {
                RentalValidation::id($identifier);
            }
        }

        RentalValidation::date($incurredDate);
        if ($paidDate !== null) {
            RentalValidation::date($paidDate);
        }

        if (($paidDate === null) !== ($transactionId === null)) {
            throw new InvalidArgumentException('A paid rental cost requires its date and canonical transaction.');
        }

        $category = trim($category);
        $length = preg_match_all('/./us', $category);
        if ($category === '' || $length === false || $length > 100) {
            throw new InvalidArgumentException('A rental cost category must contain at most 100 characters.');
        }

        $this->category = $category;
        $this->amount = RentalValidation::positiveAmount($amount);

        if (!array_is_list($allocations)) {
            throw new InvalidArgumentException('Rental cost allocations must be a list.');
        }
        $total = Money::fromIdr('0');
        $properties = [];
        $ids = [];
        foreach ($allocations as $allocation) {
            if (
                !$allocation instanceof RentalCostAllocation
                || $allocation->ownerId !== $ownerId
                || $allocation->costId !== $id
                || isset($properties[$allocation->propertyId])
                || isset($ids[$allocation->id])
            ) {
                throw new InvalidArgumentException('A cost allocation has an invalid scope or duplicate property.');
            }
            $ids[$allocation->id] = true;
            $properties[$allocation->propertyId] = true;
            $total = $total->add(Money::fromIdr($allocation->amount));
        }
        if (str_starts_with((string) Money::fromIdr($this->amount)->subtract($total), '-')) {
            throw new InvalidArgumentException('Rental cost allocations cannot exceed the cost.');
        }
    }
}
