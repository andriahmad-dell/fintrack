<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\BudgetRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use PDOException;

class BudgetService
{
    public function __construct(private readonly BudgetRepository $repository)
    {
    }

    public function findForMonth(string $ownerId, string $yearMonth): ?MonthlyBudget
    {
        $this->assertOwnerId($ownerId);
        $this->assertYearMonth($yearMonth);

        return $this->repository->findByOwnerAndMonth($ownerId, $yearMonth);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(string $ownerId, array $input): MonthlyBudget
    {
        $this->assertOwnerId($ownerId);
        $this->assertAllowedKeys($input, ['year_month', 'line_items'], 'request');
        $yearMonth = $this->requiredString($input, 'year_month', 7);
        $this->assertYearMonth($yearMonth);
        $lineItems = $this->validateLineItems($input['line_items'] ?? null, false);

        if ($this->repository->findByOwnerAndMonth($ownerId, $yearMonth) !== null) {
            throw new BudgetConflictException('year_month', 'A budget already exists for this month.');
        }

        try {
            return $this->repository->create($ownerId, $yearMonth, $lineItems);
        } catch (PDOException $exception) {
            if (self::isDuplicateMonth($exception)) {
                throw new BudgetConflictException(
                    'year_month',
                    'A budget already exists for this month.',
                    previous: $exception
                );
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    public function update(string $ownerId, string $budgetId, array $input): MonthlyBudget
    {
        $this->assertOwnerId($ownerId);
        $this->assertId($budgetId, 'id');
        $this->assertAllowedKeys($input, ['line_items'], 'request');
        $existing = $this->repository->findByOwnerAndId($ownerId, $budgetId);

        if ($existing === null) {
            throw new HttpException(404, 'The budget was not found.');
        }

        $lineItems = $this->validateLineItems($input['line_items'] ?? null, true);
        $existingIds = array_column($existing->lineItems(), 'id');

        foreach ($lineItems as $lineItem) {
            if (isset($lineItem['id']) && !in_array($lineItem['id'], $existingIds, true)) {
                throw new HttpException(404, 'The budget line item was not found.');
            }
        }

        $updated = $this->repository->update($ownerId, $budgetId, $lineItems);

        if ($updated === null) {
            throw new HttpException(404, 'The budget was not found.');
        }

        return $updated;
    }

    public function archive(string $ownerId, string $budgetId): MonthlyBudget
    {
        $this->assertOwnerId($ownerId);
        $this->assertId($budgetId, 'id');
        $budget = $this->repository->archive($ownerId, $budgetId);
        if ($budget === null) {
            throw new HttpException(404, 'The budget was not found.');
        }
        return $budget;
    }

    public function retireLine(string $ownerId, string $budgetId, string $lineId): MonthlyBudget
    {
        $this->assertOwnerId($ownerId);
        $this->assertId($budgetId, 'id');
        $this->assertId($lineId, 'line_id');
        $budget = $this->repository->retireLine($ownerId, $budgetId, $lineId);
        if ($budget === null) {
            throw new HttpException(404, 'The budget was not found.');
        }
        return $budget;
    }

    /**
     * @param mixed $value
     * @return list<array{id?: string, name: string, category: string, planned_amount: string}>
     */
    private function validateLineItems(mixed $value, bool $allowIds): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw new BudgetValidationException('line_items', 'Add at least one budget line item.');
        }

        $lineItems = [];
        $seenIds = [];

        foreach ($value as $index => $lineItem) {
            $field = 'line_items.' . $index;

            if (!is_array($lineItem)) {
                throw new BudgetValidationException($field, 'Each line item must be an object.');
            }

            $allowed = $allowIds ? ['id', 'name', 'category', 'planned_amount'] : [
                'name',
                'category',
                'planned_amount',
            ];
            $this->assertAllowedKeys($lineItem, $allowed, $field);
            $normalized = [];

            if (array_key_exists('id', $lineItem)) {
                if (!$allowIds) {
                    throw new BudgetValidationException($field . '.id', 'A new line item cannot specify an ID.');
                }

                $id = $lineItem['id'];

                if (!is_string($id) && !is_int($id)) {
                    throw new BudgetValidationException($field . '.id', 'The line item ID is invalid.');
                }

                $normalizedId = (string) $id;
                $this->assertId($normalizedId, $field . '.id');

                if (isset($seenIds[$normalizedId])) {
                    throw new BudgetValidationException($field . '.id', 'A line item may be included only once.');
                }

                $seenIds[$normalizedId] = true;
                $normalized['id'] = $normalizedId;
            }

            $normalized['name'] = $this->requiredString($lineItem, 'name', 120, $field);
            $normalized['category'] = $this->requiredString($lineItem, 'category', 80, $field);
            $normalized['planned_amount'] = $this->requiredAmount($lineItem, 'planned_amount', $field);
            $lineItems[] = $normalized;
        }

        return $lineItems;
    }

    private function requiredString(array $values, string $key, int $maximumLength, string $prefix = ''): string
    {
        $field = $prefix === '' ? $key : $prefix . '.' . $key;
        $value = $values[$key] ?? null;

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new BudgetValidationException($field, 'This field must contain valid text.');
        }

        $value = trim($value);
        $length = preg_match_all('/./us', $value);

        if ($value === '' || $length === false || $length > $maximumLength) {
            throw new BudgetValidationException(
                $field,
                sprintf('This field is required and must not exceed %d characters.', $maximumLength)
            );
        }

        return $value;
    }

    private function requiredAmount(array $values, string $key, string $prefix): string
    {
        $field = $prefix . '.' . $key;
        $value = $values[$key] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new BudgetValidationException($field, 'Enter a whole-rupiah amount.');
        }

        try {
            $amount = Money::fromIdr($value);
        } catch (InvalidArgumentException) {
            throw new BudgetValidationException($field, 'Enter a whole-rupiah amount.');
        }

        if (str_starts_with((string) $amount, '-')) {
            throw new BudgetValidationException($field, 'The planned amount cannot be negative.');
        }

        return (string) $amount;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $values, array $allowed, string $prefix): void
    {
        foreach (array_keys($values) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new BudgetValidationException($prefix, 'The request contains an unsupported field.');
            }
        }
    }

    private function assertOwnerId(string $ownerId): void
    {
        $this->assertId($ownerId, 'owner_id');
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new BudgetValidationException($field, 'This identifier is invalid.');
        }
    }

    private function assertYearMonth(string $yearMonth): void
    {
        try {
            MonthlyBudget::assertYearMonth($yearMonth);
        } catch (InvalidArgumentException) {
            throw new BudgetValidationException('year_month', 'Select a valid budget month.');
        }
    }

    private static function isDuplicateMonth(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo;

        return is_array($errorInfo)
            && (int) ($errorInfo[1] ?? 0) === 1062
            && str_contains($exception->getMessage(), 'uq_budgets_owner_month');
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
