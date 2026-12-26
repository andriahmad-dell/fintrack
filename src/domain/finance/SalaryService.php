<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\SalaryRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;

class SalaryService
{
    public function __construct(private readonly SalaryRepository $repository)
    {
    }

    /**
     * @return list<IncomeRecord>
     */
    public function findForPeriod(string $ownerId, string $earningPeriod): array
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertPeriod($earningPeriod);

        return $this->repository->findForPeriod($ownerId, $earningPeriod);
    }

    public function findByOwnerAndId(string $ownerId, string $incomeId): ?IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');

        return $this->repository->findByOwnerAndId($ownerId, $incomeId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(string $ownerId, array $input): IncomeRecord
    {
        [$values, $components] = $this->prepareCreate($ownerId, $input);

        return $this->repository->create($ownerId, $values, $components);
    }

    /**
     * Persist within a caller-owned transaction for workflows that link salary
     * creation to another aggregate.
     *
     * @param array<string, mixed> $input
     */
    public function createWithinTransaction(string $ownerId, array $input): IncomeRecord
    {
        [$values, $components] = $this->prepareCreate($ownerId, $input);

        return $this->repository->createWithinTransaction($ownerId, $values, $components);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *     array{
     *         income_type: string,
     *         source_id: ?string,
     *         amount: string,
     *         earning_period: string,
     *         received_date: ?string,
     *         source_name: ?string,
     *         notes: ?string,
     *         fiscal_year: ?int,
     *         fiscal_quarter: ?int,
     *         transaction_id: ?string
     *     },
     *     list<array{component_type: string, amount: string, notes: ?string}>
     * }
     */
    private function prepareCreate(string $ownerId, array $input): array
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertAllowedKeys($input, [
            'amount',
            'earning_period',
            'received_date',
            'source_id',
            'source_name',
            'notes',
            'fiscal_year',
            'fiscal_quarter',
            'transaction_id',
            'components',
        ]);

        $values = [
            'income_type' => 'salary',
            'source_id' => $this->optionalId($input, 'source_id'),
            'amount' => $this->requiredAmount($input, 'amount', false),
            'earning_period' => $this->requiredPeriod($input, 'earning_period'),
            'received_date' => $this->optionalDate($input, 'received_date'),
            'source_name' => $this->optionalText($input, 'source_name', 200),
            'notes' => $this->optionalNotes($input, 'notes'),
            'fiscal_year' => $this->optionalInteger($input, 'fiscal_year', 0, 65535),
            'fiscal_quarter' => $this->optionalInteger($input, 'fiscal_quarter', 1, 4),
            'transaction_id' => $this->optionalId($input, 'transaction_id'),
        ];
        $components = $this->components($input['components'] ?? []);

        return [$values, $components];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function addComponent(string $ownerId, string $incomeId, array $input): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');
        $this->assertAllowedKeys($input, ['component_type', 'amount', 'notes']);

        return $this->repository->addComponent($ownerId, $incomeId, [
            'component_type' => $this->requiredText($input, 'component_type', 60),
            'amount' => $this->requiredAmount($input, 'amount', true),
            'notes' => $this->optionalNotes($input, 'notes'),
        ]);
    }

    /** @param array<string, mixed> $input */
    public function correct(string $ownerId, string $incomeId, array $input): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');
        $this->assertAllowedKeys($input, ['amount', 'earning_period', 'received_date', 'components']);
        $amount = $this->requiredAmount($input, 'amount', false);
        $raw = $input['components'] ?? null;
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new SalaryValidationException('components', 'Supply all existing salary components.');
        }
        $ids = [];
        $plain = [];
        foreach ($raw as $index => $component) {
            if (!is_array($component)) {
                throw new SalaryValidationException('components.' . $index, 'Each salary component must be an object.');
            }
            $id = $this->optionalId($component, 'id');
            if ($id !== null && in_array($id, $ids, true)) {
                throw new SalaryValidationException('components.' . $index . '.id', 'A component cannot be repeated.');
            }
            $ids[] = $id;
            unset($component['id']);
            $plain[] = $component;
        }
        $components = $this->components($plain);
        $modelComponents = [];
        foreach ($components as $index => &$component) {
            $component['id'] = $ids[$index];
            if (str_replace(['-', ' '], '_', strtolower(trim($component['component_type']))) === 'take_home_pay'
                && $component['amount'] !== $amount) {
                throw new SalaryValidationException('components.' . $index . '.amount', 'Take-home pay must match the salary amount.');
            }
            $modelComponents[] = new SalaryComponent(
                (string) ($index + 1),
                $ownerId,
                $incomeId,
                $component['component_type'],
                $component['amount'],
                $component['notes'],
                null,
                null
            );
        }
        unset($component);
        $period = $this->requiredPeriod($input, 'earning_period');
        $receivedDate = $this->optionalDate($input, 'received_date');
        $candidate = new IncomeRecord(
            $incomeId,
            $ownerId,
            'salary',
            null,
            $amount,
            $period,
            $receivedDate,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            $modelComponents
        );
        try {
            $reconciliation = $candidate->componentReconciliation();
        } catch (InvalidArgumentException) {
            throw new SalaryValidationException('components', 'The component total exceeds the supported amount.');
        }
        if ($reconciliation !== null && !$reconciliation['matches']) {
            throw new SalaryValidationException('components', 'The components must reconcile to the salary amount.');
        }
        return $this->repository->correct($ownerId, $incomeId, [
            'amount' => $amount, 'earning_period' => $period, 'received_date' => $receivedDate,
        ], $components);
    }

    public function void(string $ownerId, string $incomeId): IncomeRecord
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($incomeId, 'id');
        return $this->repository->void($ownerId, $incomeId);
    }

    /**
     * @return list<array{component_type: string, amount: string, notes: ?string}>
     */
    private function components(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new SalaryValidationException('components', 'Salary components must be a list.');
        }

        $components = [];

        foreach ($value as $index => $component) {
            if (!is_array($component)) {
                throw new SalaryValidationException(
                    'components.' . $index,
                    'Each salary component must be an object.'
                );
            }

            $this->assertAllowedKeys($component, ['component_type', 'amount', 'notes'], 'components.' . $index);
            $components[] = [
                'component_type' => $this->requiredText($component, 'component_type', 60, 'components.' . $index),
                'amount' => $this->requiredAmount($component, 'amount', true, 'components.' . $index),
                'notes' => $this->optionalNotes($component, 'notes', 'components.' . $index),
            ];
        }

        return $components;
    }

    private function requiredAmount(array $input, string $field, bool $allowNegative, string $prefix = ''): string
    {
        $errorField = $prefix === '' ? $field : $prefix . '.' . $field;
        $value = $input[$field] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new SalaryValidationException($errorField, 'Enter a whole-rupiah amount.');
        }

        try {
            $amount = Money::fromIdr($value);
        } catch (InvalidArgumentException) {
            throw new SalaryValidationException($errorField, 'Enter a whole-rupiah amount.');
        }

        if (!$allowNegative && str_starts_with((string) $amount, '-')) {
            throw new SalaryValidationException($errorField, 'The salary summary amount cannot be negative.');
        }

        return (string) $amount;
    }

    private function requiredPeriod(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value)) {
            throw new SalaryValidationException($field, 'Select a valid earning period.');
        }

        $this->assertPeriod($value);

        return $value;
    }

    private function assertPeriod(string $value): void
    {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $value) !== 1) {
            throw new SalaryValidationException('earning_period', 'Select a valid earning period.');
        }
    }

    private function optionalDate(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (
            !is_string($value)
            || preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            throw new SalaryValidationException($field, 'Select a valid date.');
        }

        return $value;
    }

    private function optionalId(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) && !is_int($value)) {
            throw new SalaryValidationException($field, 'This identifier is invalid.');
        }

        $id = (string) $value;
        $this->assertId($id, $field);

        return $id;
    }

    private function optionalInteger(array $input, string $field, int $minimum, int $maximum): ?int
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (!is_int($value) && (!is_string($value) || preg_match('/\A[0-9]+\z/', $value) !== 1)) {
            throw new SalaryValidationException($field, 'Enter a valid integer.');
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        if ($integer === false || $integer < $minimum || $integer > $maximum) {
            throw new SalaryValidationException($field, 'Enter a valid integer.');
        }

        return $integer;
    }

    private function requiredText(array $input, string $field, int $maximumLength, string $prefix = ''): string
    {
        $errorField = $prefix === '' ? $field : $prefix . '.' . $field;
        $value = $input[$field] ?? null;

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new SalaryValidationException($errorField, 'This field must contain valid text.');
        }

        $value = trim($value);
        $length = preg_match_all('/./us', $value);

        if ($value === '' || $length === false || $length > $maximumLength) {
            throw new SalaryValidationException(
                $errorField,
                sprintf('This field is required and must not exceed %d characters.', $maximumLength)
            );
        }

        return $value;
    }

    private function optionalText(array $input, string $field, int $maximumLength): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        return $this->requiredText($input, $field, $maximumLength);
    }

    private function optionalNotes(array $input, string $field, string $prefix = ''): ?string
    {
        $errorField = $prefix === '' ? $field : $prefix . '.' . $field;

        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new SalaryValidationException($errorField, 'Notes must contain valid text.');
        }

        return $value;
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new SalaryValidationException($field, 'This identifier is invalid.');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $input, array $allowed, string $field = 'request'): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new SalaryValidationException($field, 'The request contains an unsupported field.');
            }
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
