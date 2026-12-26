<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Reports\ReportPeriod;
use RuntimeException;

class ReportRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @param array<string, string> $selection
     */
    public function findOrCreatePeriod(string $ownerId, array $selection): ReportPeriod
    {
        $this->database->execute(
            'INSERT INTO report_periods '
            . '(owner_id, period_type, start_date, end_date, date_basis, income_basis, bill_basis) '
            . 'VALUES (:owner_id, :period_type, :start_date, :end_date, :date_basis, :income_basis, :bill_basis) '
            . 'ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            [
                'owner_id' => $ownerId,
                'period_type' => $selection['period_type'],
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
                'date_basis' => $selection['date_basis'],
                'income_basis' => $selection['income_basis'],
                'bill_basis' => $selection['bill_basis'],
            ]
        );

        $row = $this->database->fetchOne(
            'SELECT id, owner_id, period_type, start_date, end_date, date_basis, income_basis, bill_basis '
            . 'FROM report_periods WHERE owner_id = :owner_id AND period_type = :period_type '
            . 'AND start_date = :start_date AND end_date = :end_date '
            . 'AND income_basis = :income_basis AND bill_basis = :bill_basis',
            [
                'owner_id' => $ownerId,
                'period_type' => $selection['period_type'],
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
                'income_basis' => $selection['income_basis'],
                'bill_basis' => $selection['bill_basis'],
            ]
        );

        if ($row === null) {
            throw new RuntimeException('The saved report period could not be loaded.');
        }

        return self::hydratePeriod($row);
    }

    public function findByOwnerAndId(string $ownerId, string $reportId): ?ReportPeriod
    {
        $row = $this->database->fetchOne(
            'SELECT id, owner_id, period_type, start_date, end_date, date_basis, income_basis, bill_basis '
            . 'FROM report_periods WHERE owner_id = :owner_id AND id = :report_id',
            ['owner_id' => $ownerId, 'report_id' => $reportId]
        );

        return $row === null ? null : self::hydratePeriod($row);
    }

    /**
     * @param array<string, string> $selection
     * @return array{
     *     incomes: list<array<string, mixed>>,
     *     transactions: list<array<string, mixed>>,
     *     bills: list<array<string, mixed>>,
     *     budgets: list<array<string, mixed>>,
     *     budget_transactions: list<array<string, mixed>>,
     *     contributions: list<array<string, mixed>>,
     *     snapshots: list<array<string, mixed>>
     * }
     */
    public function findReportData(string $ownerId, array $selection): array
    {
        $startMonth = substr($selection['start_date'], 0, 7);
        $endMonth = substr($selection['end_date'], 0, 7);
        $incomeSql = match ($selection['income_basis']) {
            'earning_period' => 'SELECT id, owner_id, income_type, amount, earning_period, received_date, source_name '
                . 'FROM income_records WHERE owner_id = :owner_id AND status = \'active\' '
                . 'AND earning_period BETWEEN :start_month AND :end_month ORDER BY earning_period, id',
            'received_date' => 'SELECT id, owner_id, income_type, amount, earning_period, received_date, source_name '
                . 'FROM income_records WHERE owner_id = :owner_id AND status = \'active\' AND received_date BETWEEN :start_date AND :end_date '
                . 'ORDER BY received_date, id',
            default => throw new RuntimeException('The report income date basis is invalid.'),
        };
        $incomeParameters = $selection['income_basis'] === 'earning_period'
            ? ['owner_id' => $ownerId, 'start_month' => $startMonth, 'end_month' => $endMonth]
            : [
                'owner_id' => $ownerId,
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
            ];
        $billDate = $selection['bill_basis'] === 'payment_date' ? 'paid_date' : 'due_date';
        $billStatusCondition = $selection['bill_basis'] === 'payment_date' ? ' AND status = \'paid\'' : ' AND status <> \'cancelled\'';
        $bills = $this->database->fetchAll(
            'SELECT id, owner_id, name, category, status, due_date, paid_date, actual_amount '
            . 'FROM bills WHERE owner_id = :owner_id AND ' . $billDate . ' BETWEEN :start_date AND :end_date'
            . $billStatusCondition . ' ORDER BY ' . $billDate . ', id',
            [
                'owner_id' => $ownerId,
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
            ]
        );

        $return = [
            'incomes' => $this->database->fetchAll($incomeSql, $incomeParameters),
            'transactions' => $this->database->fetchAll(
                'SELECT id, owner_id, transaction_type, status, amount, date, category, budget_line_item_id '
                . 'FROM transactions WHERE owner_id = :owner_id AND date BETWEEN :start_date AND :end_date '
                . 'ORDER BY date, id',
                [
                    'owner_id' => $ownerId,
                    'start_date' => $selection['start_date'],
                    'end_date' => $selection['end_date'],
                ]
            ),
            'bills' => $bills,
            'budgets' => $this->database->fetchAll(
                'SELECT item.id, item.owner_id, item.budget_id, budget.`year_month`, item.name, '
                . 'item.category, item.planned_amount '
                . 'FROM monthly_budgets AS budget '
                . 'INNER JOIN budget_line_items AS item '
                . 'ON item.owner_id = budget.owner_id AND item.budget_id = budget.id '
                . 'WHERE budget.owner_id = :owner_id AND budget.`year_month` BETWEEN :start_month AND :end_month '
                . 'ORDER BY budget.`year_month`, item.id',
                ['owner_id' => $ownerId, 'start_month' => $startMonth, 'end_month' => $endMonth]
            ),
            'budget_transactions' => $this->database->fetchAll(
                'SELECT t.id, t.owner_id, t.budget_line_item_id, '
                . 't.transaction_type, t.status, t.amount, t.date '
                . 'FROM transactions AS t '
                . 'INNER JOIN budget_line_items AS item '
                . 'ON item.owner_id = t.owner_id AND item.id = t.budget_line_item_id '
                . 'INNER JOIN monthly_budgets AS budget '
                . 'ON budget.owner_id = item.owner_id AND budget.id = item.budget_id '
                . 'WHERE t.owner_id = :owner_id '
                . 'AND budget.`year_month` BETWEEN :start_month AND :end_month '
                . 'AND t.transaction_type = :transaction_type '
                . 'AND DATE_FORMAT(t.date, \'%Y-%m\') = budget.`year_month` '
                . 'ORDER BY t.date, t.id',
                [
                    'owner_id' => $ownerId,
                    'start_month' => $startMonth,
                    'end_month' => $endMonth,
                    'transaction_type' => 'expense',
                ]
            ),
            'snapshots' => $this->database->fetchAll(
                'SELECT snapshot.id, snapshot.owner_id, snapshot.snapshot_date, account.name AS account_name, '
                . 'snapshot.reported_balance, snapshot.calculated_balance, snapshot.difference, snapshot.review_status '
                . 'FROM balance_snapshots AS snapshot '
                . 'INNER JOIN accounts AS account '
                . 'ON account.owner_id = snapshot.owner_id AND account.id = snapshot.account_id '
                . 'WHERE snapshot.owner_id = :owner_id AND snapshot.snapshot_date BETWEEN :start_date AND :end_date '
                . 'ORDER BY snapshot.snapshot_date, snapshot.id',
                [
                    'owner_id' => $ownerId,
                    'start_date' => $selection['start_date'],
                    'end_date' => $selection['end_date'],
                ]
            ),
            'contributions' => $this->database->fetchAll(
                'SELECT id, owner_id, category, amount, date FROM contributions '
                . 'WHERE owner_id = :owner_id AND date BETWEEN :start_date AND :end_date ORDER BY date, id',
                ['owner_id' => $ownerId, 'start_date' => $selection['start_date'], 'end_date' => $selection['end_date']]
            ),
        ];

        return $return;
    }

    /**
     * @param array<string, string> $selection
     * @return list<array<string, mixed>>
     */
    public function findRecords(
        string $ownerId,
        array $selection,
        string $metric
    ): array {
        $startMonth = substr($selection['start_date'], 0, 7);
        $endMonth = substr($selection['end_date'], 0, 7);
        $rangeParameters = [
            'owner_id' => $ownerId,
            'start_date' => $selection['start_date'],
            'end_date' => $selection['end_date'],
        ];

        return match ($metric) {
            'contributions' => $this->database->fetchAll(
                'SELECT id, owner_id, category, amount, date FROM contributions '
                . 'WHERE owner_id = :owner_id AND date BETWEEN :start_date AND :end_date ORDER BY date, id',
                $rangeParameters
            ),
            'income' => $this->findIncomeRecords($ownerId, $selection),
            'actual_spending', 'category_spending' => $this->database->fetchAll(
                'SELECT id, owner_id, transaction_type, status, amount, date, category '
                . 'FROM transactions WHERE owner_id = :owner_id AND transaction_type = :type '
                . 'AND status = :status AND date BETWEEN :start_date AND :end_date'
                . ' ORDER BY date, id',
                array_merge($rangeParameters, [
                    'type' => 'expense',
                    'status' => 'posted',
                ])
            ),
            'net_cash_flow' => $this->database->fetchAll(
                'SELECT id, owner_id, transaction_type, status, amount, date, category '
                . 'FROM transactions WHERE owner_id = :owner_id '
                . 'AND transaction_type IN (\'income\', \'expense\', \'rental_deposit_receipt\', \'rental_deposit_refund\') '
                . 'AND status = :status AND date BETWEEN :start_date AND :end_date ORDER BY date, id',
                array_merge($rangeParameters, ['status' => 'posted'])
            ),
            'budget_planned' => $this->database->fetchAll(
                'SELECT item.id, item.owner_id, item.budget_id, budget.`year_month`, item.name, '
                . 'item.category, item.planned_amount '
                . 'FROM monthly_budgets AS budget '
                . 'INNER JOIN budget_line_items AS item '
                . 'ON item.owner_id = budget.owner_id AND item.budget_id = budget.id '
                . 'WHERE budget.owner_id = :owner_id AND budget.`year_month` BETWEEN :start_month AND :end_month '
                . 'ORDER BY budget.`year_month`, item.id',
                ['owner_id' => $ownerId, 'start_month' => $startMonth, 'end_month' => $endMonth]
            ),
            'budget_actual' => $this->database->fetchAll(
                'SELECT t.id, t.owner_id, t.budget_line_item_id, '
                . 't.transaction_type, t.status, t.amount, t.date, t.category '
                . 'FROM transactions AS t '
                . 'INNER JOIN budget_line_items AS item '
                . 'ON item.owner_id = t.owner_id AND item.id = t.budget_line_item_id '
                . 'INNER JOIN monthly_budgets AS budget '
                . 'ON budget.owner_id = item.owner_id AND budget.id = item.budget_id '
                . 'WHERE t.owner_id = :owner_id AND t.transaction_type = :type '
                . 'AND t.status = :status '
                . 'AND budget.`year_month` BETWEEN :start_month AND :end_month '
                . 'AND DATE_FORMAT(t.date, \'%Y-%m\') = budget.`year_month` '
                . 'ORDER BY t.date, t.id',
                [
                    'owner_id' => $ownerId,
                    'type' => 'expense',
                    'status' => 'posted',
                    'start_month' => $startMonth,
                    'end_month' => $endMonth,
                ]
            ),
            'bills' => $this->findBillRecords($ownerId, $selection),
            'snapshots' => $this->database->fetchAll(
                'SELECT snapshot.id, snapshot.owner_id, snapshot.snapshot_date, account.name AS account_name, '
                . 'snapshot.reported_balance, snapshot.calculated_balance, snapshot.difference, snapshot.review_status '
                . 'FROM balance_snapshots AS snapshot '
                . 'INNER JOIN accounts AS account '
                . 'ON account.owner_id = snapshot.owner_id AND account.id = snapshot.account_id '
                . 'WHERE snapshot.owner_id = :owner_id AND snapshot.snapshot_date BETWEEN :start_date AND :end_date '
                . 'ORDER BY snapshot.snapshot_date, snapshot.id',
                $rangeParameters
            ),
            default => throw new RuntimeException('The report drill-down metric is invalid.'),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydratePeriod(array $row): ReportPeriod
    {
        return new ReportPeriod(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['period_type'],
            (string) $row['start_date'],
            (string) $row['end_date'],
            (string) $row['date_basis'],
            (string) $row['income_basis'],
            (string) $row['bill_basis']
        );
    }

    /**
     * @param array<string, string> $selection
     * @return list<array<string, mixed>>
     */
    private function findIncomeRecords(string $ownerId, array $selection): array
    {
        if ($selection['income_basis'] === 'earning_period') {
            return $this->database->fetchAll(
                'SELECT id, owner_id, income_type, amount, earning_period, received_date, source_name '
                . 'FROM income_records WHERE owner_id = :owner_id AND status = \'active\' '
                . 'AND earning_period BETWEEN :start_month AND :end_month ORDER BY earning_period, id',
                [
                    'owner_id' => $ownerId,
                    'start_month' => substr($selection['start_date'], 0, 7),
                    'end_month' => substr($selection['end_date'], 0, 7),
                ]
            );
        }

        return $this->database->fetchAll(
            'SELECT id, owner_id, income_type, amount, earning_period, received_date, source_name '
            . 'FROM income_records WHERE owner_id = :owner_id AND status = \'active\' AND received_date BETWEEN :start_date AND :end_date '
            . 'ORDER BY received_date, id',
            [
                'owner_id' => $ownerId,
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
            ]
        );
    }

    /**
     * @param array<string, string> $selection
     * @return list<array<string, mixed>>
     */
    private function findBillRecords(string $ownerId, array $selection): array
    {
        $dateColumn = $selection['bill_basis'] === 'payment_date' ? 'paid_date' : 'due_date';
        $statusCondition = $selection['bill_basis'] === 'payment_date' ? ' AND status = \'paid\'' : ' AND status <> \'cancelled\'';

        return $this->database->fetchAll(
            'SELECT id, owner_id, name, category, status, due_date, paid_date, actual_amount '
            . 'FROM bills WHERE owner_id = :owner_id AND ' . $dateColumn . ' BETWEEN :start_date AND :end_date'
            . $statusCondition . ' ORDER BY ' . $dateColumn . ', id',
            [
                'owner_id' => $ownerId,
                'start_date' => $selection['start_date'],
                'end_date' => $selection['end_date'],
            ]
        );
    }
}
