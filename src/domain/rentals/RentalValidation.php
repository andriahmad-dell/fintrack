<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final class RentalValidation
{
    public static function id(string $id): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)
        ) {
            throw new InvalidArgumentException('A rental identifier must be a positive BIGINT UNSIGNED.');
        }
    }

    public static function date(string $date): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        ) {
            throw new InvalidArgumentException('A rental date must be a valid calendar date.');
        }
    }

    public static function positiveAmount(string $amount): string
    {
        $normalized = (string) Money::fromIdr($amount);

        if ($normalized === '0' || str_starts_with($normalized, '-')) {
            throw new InvalidArgumentException('A rental amount must be positive.');
        }

        return $normalized;
    }

    public static function requiredText(string $value, int $maximumLength): string
    {
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        if ($value === '' || $length === false || $length > $maximumLength) {
            throw new InvalidArgumentException('A rental text field is empty, too long, or invalid.');
        }

        return $value;
    }
}
