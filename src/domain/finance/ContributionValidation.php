<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

final class ContributionValidation
{
    public static function id(mixed $value, string $field): string
    {
        try {
            return GoalValidation::id($value, $field);
        } catch (GoalValidationException $exception) {
            throw new ContributionValidationException($field, $exception->getMessage());
        }
    }

    public static function date(mixed $value): string
    {
        try {
            return GoalValidation::date($value, 'date');
        } catch (GoalValidationException $exception) {
            throw new ContributionValidationException('date', $exception->getMessage());
        }
    }

    public static function amount(mixed $value): string
    {
        try {
            return GoalValidation::amount($value, 'amount');
        } catch (GoalValidationException $exception) {
            throw new ContributionValidationException('amount', $exception->getMessage());
        }
    }

    public static function category(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, ['zakat', 'infaq', 'sadaqah', 'waqf', 'other'], true)) {
            throw new ContributionValidationException('category', 'Choose a valid contribution category.');
        }
        return $value;
    }

    public static function optionalText(mixed $value, string $field, int $maximum): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new ContributionValidationException($field, 'Enter valid text.');
        }
        $text = trim($value);
        if ($text === '') {
            return null;
        }
        if (preg_match_all('/./us', $text) > $maximum) {
            throw new ContributionValidationException($field, sprintf('Enter at most %d characters.', $maximum));
        }
        return $text;
    }

    /** @param array<string, mixed> $input
     *  @param list<string> $allowed
     */
    public static function keys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new ContributionValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    /** @param array<string, mixed> $input
     *  @return array{category: string, amount: string, date: string, payment_method: ?string, recipient: ?string, notes: ?string}
     */
    public static function details(array $input): array
    {
        return [
            'category' => self::category($input['category'] ?? null),
            'amount' => self::amount($input['amount'] ?? null),
            'date' => self::date($input['date'] ?? null),
            'payment_method' => self::optionalText($input['payment_method'] ?? null, 'payment_method', 120),
            'recipient' => self::optionalText($input['recipient'] ?? null, 'recipient', 200),
            'notes' => self::optionalText($input['notes'] ?? null, 'notes', 4000),
        ];
    }
}
