<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\MonthlyBudget;
use FinTrack\Support\HttpException;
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
                'SELECT id, owner_id, `year_month`, status FROM monthly_budgets '
                . 'WHERE owner_id = :owner_id AND id = :budget_id FOR UPDATE',
                ['owner_id' => $ownerId, 'budget_id' => $budgetId]
            );

            if ($budgetRow === null) {
                return null;
            }

            if ($budgetRow['status'] === 'archived') {
                throw new HttpException(409, 'Archived budgets cannot be edited.');
            }
            $before = $this->hydrate($budgetRow);
            foreach ($lineItems as $lineItem) {
                if (isset($lineItem['id'])) {
                    $existingLineItem = $database->fetchOne(
                        'SELECT id, status FROM budget_line_items '
                        . 'WHERE owner_id = :owner_id AND budget_id = :budget_id AND id = :line_item_id FOR UPDATE',
                        [
                            'owner_id' => $ownerId,
                            'budget_id' => $budgetId,
                            'line_item_id' => $lineItem['id'],
                        ]
                    );

                    if ($existingLineItem === null) {
                        throw new RuntimeException('The budget line item changed before it could be updated.');
                    }
                    if ($existingLineItem['status'] === 'retired') {
                        throw new HttpException(409, 'Retired budget lines cannot be edited.');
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

            $updated = $this->findByOwnerAndId($ownerId, $budgetId);
            if ($updated === null) {
                throw new RuntimeException('The updated budget could not be loaded.');
            }
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'budget',
                $budgetId,
                'corrected',
                $this->financialContext($before),
                $this->financialContext($updated)
            );
            return $updated;
        });
    }

    public function archive(string $ownerId, string $budgetId): ?MonthlyBudget
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $budgetId): ?MonthlyBudget {
            $row = $database->fetchOne(
                'SELECT id, owner_id, `year_month`, status FROM monthly_budgets '
                . 'WHERE owner_id = :owner_id AND id = :budget_id FOR UPDATE',
                ['owner_id' => $ownerId, 'budget_id' => $budgetId]
            );
            if ($row === null) {
                return null;
            }

            $before = $this->hydrate($row);
            if ($before->status === 'archived') {
                return $before;
            }
            $database->execute(
                'UPDATE monthly_budgets SET status = :status WHERE owner_id = :owner_id AND id = :budget_id',
                ['status' => 'archived', 'owner_id' => $ownerId, 'budget_id' => $budgetId]
            );
            $row['status'] = 'archived';
            $after = $this->hydrate($row);
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'budget',
                $budgetId,
                'archived',
                $this->financialContext($before),
                $this->financialContext($after)
            );
            return $after;
        });
    }

    public function retireLine(string $ownerId, string $budgetId, string $lineId): ?MonthlyBudget
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $budgetId, $lineId): ?MonthlyBudget {
            $row = $database->fetchOne(
                'SELECT id, owner_id, `year_month`, status FROM monthly_budgets '
                . 'WHERE owner_id = :owner_id AND id = :budget_id FOR UPDATE',
                ['owner_id' => $ownerId, 'budget_id' => $budgetId]
            );
            if ($row === null) {
                return null;
            }
            if ($row['status'] === 'archived') {
                throw new HttpException(409, 'Archived budgets cannot be edited.');
            }
            $line = $database->fetchOne(
                'SELECT id, status FROM budget_line_items '
                . 'WHERE owner_id = :owner_id AND budget_id = :budget_id AND id = :line_item_id FOR UPDATE',
                ['owner_id' => $ownerId, 'budget_id' => $budgetId, 'line_item_id' => $lineId]
            );
            if ($line === null) {
                throw new HttpException(404, 'The budget line item was not found.');
            }
            $before = $this->hydrate($row);
            if ($line['status'] === 'retired') {
                return $before;
            }
            $database->execute(
                'UPDATE budget_line_items SET status = :status '
                . 'WHERE owner_id = :owner_id AND budget_id = :budget_id AND id = :line_item_id',
                ['status' => 'retired', 'owner_id' => $ownerId, 'budget_id' => $budgetId, 'line_item_id' => $lineId]
            );
            $after = $this->hydrate($row);
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'budget',
                $budgetId,
                'retired',
                $this->financialContext($before),
                $this->financialContext($after)
            );
            return $after;
        });
    }

    private function financialContext(MonthlyBudget $budget): array
    {
        return [
            'year_month' => $budget->yearMonth,
            'status' => $budget->status,
            'line_items' => array_map(static fn (array $item): array => [
                'id' => $item['id'], 'planned_amount' => $item['planned_amount'], 'status' => $item['status'],
            ], $budget->lineItems()),
        ];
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
            'SELECT id, owner_id, budget_id, name, category, planned_amount, status, '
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
     *     status: string,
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
            'status' => (string) $row['status'],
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
