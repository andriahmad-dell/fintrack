<?php

declare(strict_types=1);

namespace FinTrack\Domain\Zakat;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final class ZakatSettingsService
{
    /** @return array{salary_rate: string, rental_rate: string, custom_rate: ?string, basis: string, threshold: string, deduction: string} */
    public function defaults(): array
    {
        return [
            'salary_rate' => '2.5', 'rental_rate' => '5', 'custom_rate' => null,
            'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{salary_rate: string, rental_rate: string, custom_rate: ?string, basis: string, threshold: string, deduction: string}
     */
    public function normalize(array $input): array
    {
        if (array_diff(array_keys($input), ['salary_rate', 'rental_rate', 'custom_rate', 'basis', 'threshold', 'deduction']) !== []) {
            throw new ZakatValidationException('settings', 'The settings contain unsupported fields.');
        }

        $custom = $input['custom_rate'] ?? null;
        return [
            'salary_rate' => self::rate($input['salary_rate'] ?? null, 'salary_rate'),
            'rental_rate' => self::rate($input['rental_rate'] ?? null, 'rental_rate'),
            'custom_rate' => $custom === null || $custom === '' ? null : self::rate($custom, 'custom_rate'),
            'basis' => self::basis($input['basis'] ?? null),
            'threshold' => (string) self::amount($input['threshold'] ?? null, 'threshold'),
            'deduction' => (string) self::amount($input['deduction'] ?? null, 'deduction'),
        ];
    }

    public static function rate(mixed $value, string $field): string
    {
        if (!is_string($value) || preg_match('/\A(?:0|[1-9]\d{0,19})(?:\.\d{1,8})?\z/', $value) !== 1) {
            throw new ZakatValidationException($field, 'Select a non-negative percentage with up to eight decimal places.');
        }
        return $value;
    }

    public static function basis(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, ['earning_period', 'received_date'], true)) {
            throw new ZakatValidationException('basis', 'Select earning period or receipt date.');
        }
        return $value;
    }

    public static function amount(mixed $value, string $field): Money
    {
        if (!is_string($value) || preg_match('/\A\d+\z/', $value) !== 1) {
            throw new ZakatValidationException($field, 'Enter a non-negative whole-rupiah amount.');
        }
        try {
            return Money::fromIdr($value);
        } catch (InvalidArgumentException $exception) {
            throw new ZakatValidationException($field, 'The amount exceeds supported precision.');
        }
    }
}
