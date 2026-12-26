<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final class GoalValidation
{
    public static function id(mixed $value, string $field): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new GoalValidationException($field, 'Select a valid identifier.');
        }
        $id = (string) $value;
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw new GoalValidationException($field, 'Select a valid identifier.');
        }
        return $id;
    }

    public static function date(mixed $value, string $field): string
    {
        if (!is_string($value)
            || preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || (int) substr($value, 0, 4) < 1000
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw new GoalValidationException($field, 'Select a valid calendar date.');
        }
        return $value;
    }

    public static function amount(mixed $value, string $field): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new GoalValidationException($field, 'Enter a positive whole-rupiah amount.');
        }
        try {
            $amount = (string) Money::fromIdr($value);
        } catch (InvalidArgumentException) {
            throw new GoalValidationException($field, 'Enter a positive whole-rupiah amount within 20 digits.');
        }
        if ($amount === '0' || str_starts_with($amount, '-')) {
            throw new GoalValidationException($field, 'Enter a positive whole-rupiah amount.');
        }
        return $amount;
    }

    public static function name(mixed $value): string
    {
        if (!is_string($value)) {
            throw new GoalValidationException('name', 'Enter a goal name.');
        }
        $name = trim($value);
        $length = preg_match_all('/./us', $name);
        if ($name === '' || $length === false || $length > 120) {
            throw new GoalValidationException('name', 'Enter a goal name of at most 120 characters.');
        }
        return $name;
    }
}
