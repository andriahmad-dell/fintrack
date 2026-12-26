<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use InvalidArgumentException;

final readonly class RentalVacancy
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $propertyId,
        public string $startDate,
        public ?string $endDate
    ) {
        foreach (['id' => $id, 'owner_id' => $ownerId, 'property_id' => $propertyId] as $field => $value) {
            if (
                preg_match('/\A[1-9][0-9]{0,19}\z/', $value) !== 1
                || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)
            ) {
                throw new InvalidArgumentException('RentalVacancy.' . $field . ' must be a positive identifier.');
            }
        }

        self::assertPeriod($startDate, $endDate);
    }

    public function overlaps(string $startDate, ?string $endDate): bool
    {
        self::assertPeriod($startDate, $endDate);

        return ($this->endDate === null || $startDate <= $this->endDate)
            && ($endDate === null || $this->startDate <= $endDate);
    }

    private static function assertPeriod(string $startDate, ?string $endDate): void
    {
        self::assertDate($startDate);

        if ($endDate !== null) {
            self::assertDate($endDate);

            if ($endDate < $startDate) {
                throw new InvalidArgumentException('The period end date cannot precede its start date.');
            }
        }
    }

    private static function assertDate(string $date): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        ) {
            throw new InvalidArgumentException('The period must use valid calendar dates.');
        }
    }
}
