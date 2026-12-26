<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\OtherIncomeRepository;
use InvalidArgumentException;

class OtherIncomeService
{
    public function __construct(private readonly OtherIncomeRepository $repository)
    {
    }

    /**
     * @return list<IncomeRecord>
     */
    public function findForPeriod(string $ownerId, string $period, string $basis): array
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertPeriod($period);

        if (!in_array($basis, ['earning_period', 'received_date'], true)) {
            throw new OtherIncomeValidationException('basis', 'Select an earning-period or received-date basis.');
        }

        return $this->repository->findForPeriod($ownerId, $period, $basis);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(string $ownerId, array $input): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertAllowedKeys($input, [
            'source_id',
            'amount',
            'earning_period',
            'received_date',
            'notes',
            'fiscal_year',
            'fiscal_quarter',
        ]);
        $values = [
            'source_id' => $this->requiredId($input, 'source_id'),
            'amount' => $this->requiredAmount($input),
            'earning_period' => $this->requiredPeriod($input),
            'received_date' => $this->requiredDate($input),
            'notes' => $this->optionalNotes($input),
            'fiscal_year' => $this->optionalInteger($input, 'fiscal_year', 0, 65535),
            'fiscal_quarter' => $this->optionalInteger($input, 'fiscal_quarter', 1, 4),
        ];

        return $this->repository->create($ownerId, $values);
    }

    /** @param array<string, mixed> $input */
    public function correct(string $ownerId, string $incomeId, array $input): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');
        $this->assertAllowedKeys($input, ['amount', 'earning_period', 'received_date']);
        return $this->repository->change($ownerId, $incomeId, [
            'amount' => $this->requiredAmount($input),
            'earning_period' => $this->requiredPeriod($input),
            'received_date' => $this->requiredDate($input),
        ]);
    }

    public function void(string $ownerId, string $incomeId): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');
        return $this->repository->change($ownerId, $incomeId, null);
    }

    private function requiredAmount(array $input): string
    {
        $value = $input['amount'] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new OtherIncomeValidationException('amount', 'Enter a whole-rupiah amount.');
        }

        try {
            $amount = Money::fromIdr($value);
        } catch (InvalidArgumentException $exception) {
            throw new OtherIncomeValidationException('amount', 'Enter a whole-rupiah amount.', $exception);
        }

        if (str_starts_with((string) $amount, '-')) {
            throw new OtherIncomeValidationException('amount', 'Income cannot be negative.');
        }

        return (string) $amount;
    }

    private function requiredId(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new OtherIncomeValidationException($field, 'Select an active income source.');
        }

        $id = (string) $value;
        $this->assertId($id, $field);

        return $id;
    }

    private function requiredPeriod(array $input): string
    {
        $value = $input['earning_period'] ?? null;

        if (!is_string($value)) {
            throw new OtherIncomeValidationException('earning_period', 'Select a valid earning period.');
        }

        $this->assertPeriod($value, 'earning_period', 'Select a valid earning period.');

        return $value;
    }

    private function assertPeriod(
        string $value,
        string $field = 'period',
        string $message = 'Select a valid reporting period.'
    ): void {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $value) !== 1) {
            throw new OtherIncomeValidationException($field, $message);
        }
    }

    private function requiredDate(array $input): string
    {
        $value = $input['received_date'] ?? null;

        if (
            !is_string($value)
            || preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            throw new OtherIncomeValidationException('received_date', 'Select a valid received date.');
        }

        return $value;
    }

    private function optionalNotes(array $input): ?string
    {
        if (!array_key_exists('notes', $input) || $input['notes'] === null) {
            return null;
        }

        $value = $input['notes'];

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new OtherIncomeValidationException('notes', 'Notes must contain valid text.');
        }

        return $value;
    }

    private function optionalInteger(array $input, string $field, int $minimum, int $maximum): ?int
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (!is_int($value) && (!is_string($value) || preg_match('/\A[0-9]+\z/', $value) !== 1)) {
            throw new OtherIncomeValidationException($field, 'Enter a valid integer.');
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        if ($integer === false || $integer < $minimum || $integer > $maximum) {
            throw new OtherIncomeValidationException($field, 'Enter a valid integer.');
        }

        return $integer;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new OtherIncomeValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new OtherIncomeValidationException($field, 'This identifier is invalid.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
