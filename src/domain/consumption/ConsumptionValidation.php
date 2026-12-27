<?php

declare(strict_types=1);

namespace FinTrack\Domain\Consumption;

final class ConsumptionValidation
{
    public const CATEGORIES = [
        'electricity',
        'water',
        'phone_mobile',
        'internet',
        'household',
        'vehicle_fuel_maintenance',
    ];

    public static function validId(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    public static function validCategory(string $value): bool
    {
        return in_array($value, self::CATEGORIES, true);
    }

    public static function validDate(string $value): bool
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function validPeriod(string $value): bool
    {
        if (preg_match('/\A\d{4}-\d{2}\z/', $value) !== 1) {
            return false;
        }
        [$year, $month] = array_map('intval', explode('-', $value));
        return $year >= 1 && $month >= 1 && $month <= 12;
    }

    public static function validAmount(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    public static function quantityUnit(mixed $quantity, mixed $unit): void
    {
        if ($quantity === null && $unit === null) {
            return;
        }
        if (!is_string($quantity) || preg_match('/\A(?:0*[1-9][0-9]*(?:\.[0-9]{1,8})?|0*\.[0-9]{1,8}[1-9][0-9]*)\z/', $quantity) !== 1
            || !is_string($unit) || preg_match('/\A[^\p{Cc}\p{Cf}]{1,32}\z/u', trim($unit)) !== 1) {
            throw new \InvalidArgumentException('Supply a positive quantity and a valid unit together.');
        }
    }

    public static function compatible(string $leftUnit, string $rightUnit): bool
    {
        return hash_equals(trim($leftUnit), trim($rightUnit));
    }
}
