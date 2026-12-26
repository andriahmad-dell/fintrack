<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class MonthlyBudget
{
    /**
     * @param list<array{
     *     id: string,
     *     owner_id: string,
     *     budget_id: string,
     *     name: string,
     *     category: string,
     *     planned_amount: string,
     *     status: string,
     *     seed_source_key: ?string,
     *     seed_payload_hash: ?string
     * }> $lineItems
     * @param list<array{
     *     id: string,
     *     owner_id: string,
     *     budget_line_item_id: ?string,
     *     transaction_type: string,
     *     status: string,
     *     amount: string,
     *     date: string
     * }> $actualValues
     */
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $yearMonth,
        public string $status,
        private array $lineItems,
        private array $actualValues
    ) {
        self::assertId($id, 'MonthlyBudget.id');
        self::assertId($ownerId, 'MonthlyBudget.owner_id');
        self::assertYearMonth($yearMonth);

        if (!in_array($status, ['draft', 'active', 'archived'], true)) {
            throw new InvalidArgumentException('MonthlyBudget.status is invalid.');
        }

        if (!array_is_list($lineItems) || !array_is_list($actualValues)) {
            throw new InvalidArgumentException('Budget line items and actual values must be lists.');
        }

        foreach ($lineItems as $lineItem) {
            self::validateLineItem($lineItem, $ownerId, $id);
        }

        foreach ($actualValues as $actualValue) {
            self::validateActualValue($actualValue);
        }
    }

    public static function assertYearMonth(string $yearMonth): void
    {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $yearMonth) !== 1) {
            throw new InvalidArgumentException('MonthlyBudget.year_month must use YYYY-MM with a valid month.');
        }
    }

    /**
     * @return list<array{
     *     id: string,
     *     owner_id: string,
     *     budget_id: string,
     *     name: string,
     *     category: string,
     *     planned_amount: string,
     *     status: string,
     *     seed_source_key: ?string,
     *     seed_payload_hash: ?string
     * }>
     */
    public function lineItems(): array
    {
        return $this->lineItems;
    }

    /**
     * Actual values remain references to their canonical transactions.
     *
     * @return list<array{
     *     id: string,
     *     owner_id: string,
     *     budget_line_item_id: ?string,
     *     transaction_type: string,
     *     status: string,
     *     amount: string,
     *     date: string
     * }>
     */
    public function actualValues(): array
    {
        return $this->actualValues;
    }

    public function actualAmount(string $lineItemId): Money
    {
        $this->lineItem($lineItemId);
        $actual = Money::fromIdr('0');

        foreach ($this->actualValues as $actualValue) {
            if (
                $actualValue['owner_id'] !== $this->ownerId
                || $actualValue['budget_line_item_id'] !== $lineItemId
                || $actualValue['transaction_type'] !== 'expense'
                || $actualValue['status'] !== 'posted'
                || substr($actualValue['date'], 0, 7) !== $this->yearMonth
            ) {
                continue;
            }

            $actual = $actual->add(Money::fromIdr($actualValue['amount']));
        }

        return $actual;
    }

    public function variance(string $lineItemId): Money
    {
        $lineItem = $this->lineItem($lineItemId);

        return Money::fromIdr($lineItem['planned_amount'])->subtract($this->actualAmount($lineItemId));
    }

    /**
     * @return array{
     *     id: string,
     *     year_month: string,
     *     status: string,
     *     line_items: list<array{
     *         id: string,
     *         name: string,
     *         category: string,
     *         planned_amount: string,
     *         status: string,
     *         actual_amount: string,
     *         variance: string
     *     }>
     * }
     */
    public function toArray(): array
    {
        $lineItems = [];

        foreach ($this->lineItems as $lineItem) {
            $lineItems[] = [
                'id' => $lineItem['id'],
                'name' => $lineItem['name'],
                'category' => $lineItem['category'],
                'planned_amount' => $lineItem['planned_amount'],
                'status' => $lineItem['status'],
                'actual_amount' => (string) $this->actualAmount($lineItem['id']),
                'variance' => (string) $this->variance($lineItem['id']),
            ];
        }

        return [
            'id' => $this->id,
            'year_month' => $this->yearMonth,
            'status' => $this->status,
            'line_items' => $lineItems,
        ];
    }

    /**
     * @param array<string, mixed> $lineItem
     */
    private static function validateLineItem(array $lineItem, string $ownerId, string $budgetId): void
    {
        foreach (['id', 'owner_id', 'budget_id', 'name', 'category', 'planned_amount', 'status'] as $field) {
            if (!isset($lineItem[$field]) || !is_string($lineItem[$field])) {
                throw new InvalidArgumentException('BudgetLineItem.' . $field . ' is invalid.');
            }
        }

        foreach (['seed_source_key', 'seed_payload_hash'] as $field) {
            if (!array_key_exists($field, $lineItem)) {
                throw new InvalidArgumentException('BudgetLineItem.' . $field . ' is invalid.');
            }
        }

        self::assertId($lineItem['id'], 'BudgetLineItem.id');
        self::assertId($lineItem['owner_id'], 'BudgetLineItem.owner_id');
        self::assertId($lineItem['budget_id'], 'BudgetLineItem.budget_id');

        if ($lineItem['owner_id'] !== $ownerId || $lineItem['budget_id'] !== $budgetId) {
            throw new InvalidArgumentException('BudgetLineItem ownership does not match its budget.');
        }

        self::assertText($lineItem['name'], 120, 'BudgetLineItem.name');
        self::assertText($lineItem['category'], 80, 'BudgetLineItem.category');
        if (!in_array($lineItem['status'], ['active', 'retired'], true)) {
            throw new InvalidArgumentException('BudgetLineItem.status is invalid.');
        }

        try {
            $amount = Money::fromIdr($lineItem['planned_amount']);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('BudgetLineItem.planned_amount must be whole, non-negative IDR.');
        }

        if (str_starts_with((string) $amount, '-')) {
            throw new InvalidArgumentException('BudgetLineItem.planned_amount must be non-negative.');
        }

        self::assertNullableAscii($lineItem['seed_source_key'] ?? null, 191, 'BudgetLineItem.seed_source_key');
        self::assertNullableAscii($lineItem['seed_payload_hash'] ?? null, 64, 'BudgetLineItem.seed_payload_hash');

        if (
            $lineItem['seed_payload_hash'] !== null
            && strlen($lineItem['seed_payload_hash']) !== 64
        ) {
            throw new InvalidArgumentException('BudgetLineItem.seed_payload_hash must contain 64 characters.');
        }
    }

    /**
     * @param array<string, mixed> $actualValue
     */
    private static function validateActualValue(array $actualValue): void
    {
        foreach (['id', 'owner_id', 'transaction_type', 'status', 'amount', 'date'] as $field) {
            if (!isset($actualValue[$field]) || !is_string($actualValue[$field])) {
                throw new InvalidArgumentException('MonthlyBudget.actual_values contains an invalid transaction reference.');
            }
        }

        self::assertId($actualValue['id'], 'Transaction.id');
        self::assertId($actualValue['owner_id'], 'Transaction.owner_id');
        $lineItemId = $actualValue['budget_line_item_id'] ?? null;

        if ($lineItemId !== null) {
            if (!is_string($lineItemId)) {
                throw new InvalidArgumentException('Transaction.budget_line_item_id is invalid.');
            }

            self::assertId($lineItemId, 'Transaction.budget_line_item_id');
        }

        if (!in_array($actualValue['transaction_type'], ['income', 'expense', 'transfer', 'card_payment'], true)) {
            throw new InvalidArgumentException('Transaction.transaction_type is invalid.');
        }

        if (!in_array($actualValue['status'], ['posted', 'void'], true)) {
            throw new InvalidArgumentException('Transaction.status is invalid.');
        }

        try {
            $amount = Money::fromIdr($actualValue['amount']);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Transaction.amount must be a non-negative whole IDR amount.');
        }

        if (str_starts_with((string) $amount, '-')) {
            throw new InvalidArgumentException('Transaction.amount must be non-negative.');
        }

        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $actualValue['date']) !== 1
            || !checkdate(
                (int) substr($actualValue['date'], 5, 2),
                (int) substr($actualValue['date'], 8, 2),
                (int) substr($actualValue['date'], 0, 4)
            )
        ) {
            throw new InvalidArgumentException('Transaction.date must be a valid calendar date.');
        }
    }

    private function lineItem(string $lineItemId): array
    {
        foreach ($this->lineItems as $lineItem) {
            if ($lineItem['id'] === $lineItemId) {
                return $lineItem;
            }
        }

        throw new InvalidArgumentException('The budget line item does not belong to this budget.');
    }

    private static function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function assertText(string $value, int $maximumLength, string $field): void
    {
        $length = preg_match_all('/./us', $value);

        if (trim($value) === '' || $length === false || $length > $maximumLength) {
            throw new InvalidArgumentException($field . ' is required and has an invalid length.');
        }
    }

    private static function assertNullableAscii(mixed $value, int $maximumLength, string $field): void
    {
        if (
            $value !== null
            && (
                !is_string($value)
                || strlen($value) > $maximumLength
                || preg_match('/\A[\x00-\x7f]*\z/D', $value) !== 1
            )
        ) {
            throw new InvalidArgumentException($field . ' must be nullable ASCII within its maximum length.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
