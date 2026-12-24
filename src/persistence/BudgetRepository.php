<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\MonthlyBudget;
use RuntimeException;

class BudgetRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function findByOwnerAndMonth(string $ownerId, string $yearMonth): ?MonthlyBudget
    {
        $row = $this->database->fetchOne(
            'SELECT id, owner_id, `year_month`, status FROM monthly_budgets '
            . 'WHERE owner_id = :owner_id AND `year_month` = :year_month',
            ['owner_id' => $ownerId, 'year_month' => $yearMonth]
        );

        return $row === null ? null : $this->hydrate($row);
    }

    public function findByOwnerAndId(string $ownerId, string $budgetId): ?MonthlyBudget
    {
        $row = $this->database->fetchOne(
            'SELECT id, owner_id, `year_month`, status FROM monthly_budgets '
            . 'WHERE owner_id = :owner_id AND id = :budget_id',
            ['owner_id' => $ownerId, 'budget_id' => $budgetId]
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * @param list<array{name: string, category: string, planned_amount: string}> $lineItems
     */
    public function create(string $ownerId, string $yearMonth, array $lineItems): MonthlyBudget
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $yearMonth, $lineItems): MonthlyBudget {
            $database->execute(
                'INSERT INTO monthly_budgets (owner_id, `year_month`, status) '
                . 'VALUES (:owner_id, :year_month, :status)',
                ['owner_id' => $ownerId, 'year_month' => $yearMonth, 'status' => 'active']
            );

            $budgetRow = $database->fetchOne(
                'SELECT id FROM monthly_budgets WHERE owner_id = :owner_id AND `year_month` = :year_month',
                ['owner_id' => $ownerId, 'year_month' => $yearMonth]
            );

            if ($budgetRow === null) {
                throw new RuntimeException('The newly created budget could not be loaded.');
            }

            $budgetId = (string) $budgetRow['id'];

            foreach ($lineItems as $lineItem) {
                $this->insertLineItem($database, $ownerId, $budgetId, $lineItem);
            }

            $budget = $this->findByOwnerAndId($ownerId, $budgetId);

            if ($budget === null) {
                throw new RuntimeException('The newly created budget could not be loaded.');
            }

            return $budget;
        });
    }

    /**
     * @param list<array{id?: string, name: string, category: string, planned_amount: string}> $lineItems
     */
    public function update(string $ownerId, string $budgetId, array $lineItems): ?MonthlyBudget
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $budgetId, $lineItems): ?MonthlyBudget {
            $budgetRow = $database->fetchOne(
                'SELECT id FROM monthly_budgets WHERE owner_id = :owner_id AND id = :budget_id',
                ['owner_id' => $ownerId, 'budget_id' => $budgetId]
            );

            if ($budgetRow === null) {
                return null;
            }

            foreach ($lineItems as $lineItem) {
                if (isset($lineItem['id'])) {
                    $existingLineItem = $database->fetchOne(
                        'SELECT id FROM budget_line_items '
                        . 'WHERE owner_id = :owner_id AND budget_id = :budget_id AND id = :line_item_id',
                        [
                            'owner_id' => $ownerId,
                            'budget_id' => $budgetId,
                            'line_item_id' => $lineItem['id'],
                        ]
                    );

                    if ($existingLineItem === null) {
                        throw new RuntimeException('The budget line item changed before it could be updated.');
                    }

                    $database->execute(
                        'UPDATE budget_line_items SET name = :name, category = :category, '
                        . 'planned_amount = :planned_amount '
                        . 'WHERE owner_id = :owner_id AND budget_id = :budget_id AND id = :line_item_id',
                        [
                            'name' => $lineItem['name'],
                            'category' => $lineItem['category'],
                            'planned_amount' => $lineItem['planned_amount'],
                            'owner_id' => $ownerId,
                            'budget_id' => $budgetId,
                            'line_item_id' => $lineItem['id'],
                        ]
                    );

                    continue;
                }

                $this->insertLineItem($database, $ownerId, $budgetId, $lineItem);
            }

            return $this->findByOwnerAndId($ownerId, $budgetId);
        });
    }

    /**
     * @param array<string, mixed> $budgetRow
     */
    private function hydrate(array $budgetRow): MonthlyBudget
    {
        $ownerId = (string) $budgetRow['owner_id'];
        $budgetId = (string) $budgetRow['id'];
        $yearMonth = (string) $budgetRow['year_month'];
        $lineItems = $this->database->fetchAll(
            'SELECT id, owner_id, budget_id, name, category, planned_amount, '
            . 'seed_source_key, seed_payload_hash FROM budget_line_items '
            . 'WHERE owner_id = :owner_id AND budget_id = :budget_id ORDER BY id',
            ['owner_id' => $ownerId, 'budget_id' => $budgetId]
        );
        $actualValues = $this->database->fetchAll(
            'SELECT t.id, t.owner_id, t.budget_line_item_id, t.transaction_type, '
            . 't.status, t.amount, t.date '
            . 'FROM transactions AS t '
            . 'INNER JOIN budget_line_items AS item '
            . 'ON item.owner_id = t.owner_id AND item.id = t.budget_line_item_id '
            . 'WHERE t.owner_id = :owner_id AND item.budget_id = :budget_id '
            . 'AND t.transaction_type = :transaction_type AND t.status = :status '
            . 'AND DATE_FORMAT(t.date, \'%Y-%m\') = :year_month ORDER BY t.date, t.id',
            [
                'owner_id' => $ownerId,
                'budget_id' => $budgetId,
                'transaction_type' => 'expense',
                'status' => 'posted',
                'year_month' => $yearMonth,
            ]
        );

        return new MonthlyBudget(
            $budgetId,
            $ownerId,
            $yearMonth,
            (string) $budgetRow['status'],
            array_map(self::normalizeLineItem(...), $lineItems),
            array_map(self::normalizeActualValue(...), $actualValues)
        );
    }

    /**
     * @param array{name: string, category: string, planned_amount: string} $lineItem
     */
    private function insertLineItem(
        Database $database,
        string $ownerId,
        string $budgetId,
        array $lineItem
    ): void {
        $database->execute(
            'INSERT INTO budget_line_items '
            . '(owner_id, budget_id, name, category, planned_amount, seed_source_key, seed_payload_hash) '
            . 'VALUES (:owner_id, :budget_id, :name, :category, :planned_amount, NULL, NULL)',
            [
                'owner_id' => $ownerId,
                'budget_id' => $budgetId,
                'name' => $lineItem['name'],
                'category' => $lineItem['category'],
                'planned_amount' => $lineItem['planned_amount'],
            ]
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *     id: string,
     *     owner_id: string,
     *     budget_id: string,
     *     name: string,
     *     category: string,
     *     planned_amount: string,
     *     seed_source_key: ?string,
     *     seed_payload_hash: ?string
     * }
     */
    private static function normalizeLineItem(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'owner_id' => (string) $row['owner_id'],
            'budget_id' => (string) $row['budget_id'],
            'name' => (string) $row['name'],
            'category' => (string) $row['category'],
            'planned_amount' => (string) $row['planned_amount'],
            'seed_source_key' => $row['seed_source_key'] === null ? null : (string) $row['seed_source_key'],
            'seed_payload_hash' => $row['seed_payload_hash'] === null ? null : (string) $row['seed_payload_hash'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *     id: string,
     *     owner_id: string,
     *     budget_line_item_id: ?string,
     *     transaction_type: string,
     *     status: string,
     *     amount: string,
     *     date: string
     * }
     */
    private static function normalizeActualValue(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'owner_id' => (string) $row['owner_id'],
            'budget_line_item_id' => $row['budget_line_item_id'] === null
                ? null
                : (string) $row['budget_line_item_id'],
            'transaction_type' => (string) $row['transaction_type'],
            'status' => (string) $row['status'],
            'amount' => (string) $row['amount'],
            'date' => (string) $row['date'],
        ];
    }
}
