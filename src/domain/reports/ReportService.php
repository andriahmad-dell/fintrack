<?php

declare(strict_types=1);

namespace FinTrack\Domain\Reports;

use FinTrack\Domain\Finance\Money;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use RuntimeException;

class ReportService
{
    private const METRICS = [
        'income',
        'actual_spending',
        'budget_planned',
        'budget_actual',
        'net_cash_flow',
        'category_spending',
        'bills',
        'snapshots',
        'contributions',
    ];

    public function __construct(private readonly ReportRepository $repository)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function buildReport(string $ownerId, array $query): array
    {
        $this->assertId($ownerId, 'owner_id');

        foreach (array_keys($query) as $key) {
            if (!is_string($key) || !in_array($key, ['period', 'income_basis', 'bill_basis'], true)) {
                throw new ReportValidationException('request', 'The report request contains an unsupported field.');
            }
        }

        $period = $query['period'] ?? date('Y-m');
        $incomeBasis = $query['income_basis'] ?? 'earning_period';
        $billBasis = $query['bill_basis'] ?? 'due_date';

        if (!is_string($period)) {
            throw new ReportValidationException('period', 'Enter a valid report period.');
        }

        if (!is_string($incomeBasis)) {
            throw new ReportValidationException('income_basis', 'Choose an available income date basis.');
        }

        if (!is_string($billBasis)) {
            throw new ReportValidationException('bill_basis', 'Choose an available bill date basis.');
        }

        $selection = ReportPeriod::parse($period, $incomeBasis, $billBasis);
        $savedPeriod = $this->repository->findOrCreatePeriod($ownerId, $selection);

        if ($savedPeriod->ownerId !== $ownerId) {
            throw new RuntimeException('The report repository returned an invalid owner scope.');
        }

        $currentData = $this->repository->findReportData($ownerId, $selection);
        $comparisonSelection = ReportPeriod::comparisonSelection($selection);

        return [
            'period' => $savedPeriod->toArray(),
            'metrics' => $this->aggregate($ownerId, $selection, $currentData),
            'comparison' => $comparisonSelection === null ? null : [
                'period' => $comparisonSelection,
                'metrics' => $this->aggregate(
                    $ownerId,
                    $comparisonSelection,
                    $this->repository->findReportData($ownerId, $comparisonSelection)
                ),
            ],
        ];
    }

    /**
     * @return array{period: array<string, mixed>, metric: string, category: ?string, basis: string, records: list<array<string, mixed>>}
     */
    public function findRecords(
        string $ownerId,
        string $reportId,
        string $metric
    ): array {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($reportId, 'id');

        if (!in_array($metric, self::METRICS, true)) {
            throw new ReportValidationException('metric', 'Choose an available report metric.');
        }

        $period = $this->repository->findByOwnerAndId($ownerId, $reportId);

        if ($period === null) {
            throw new HttpException(404, 'The requested report was not found.');
        }

        $periodData = $period->toArray();
        $rawRecords = $this->repository->findRecords($ownerId, $periodData, $metric);
        $records = [];

        foreach ($rawRecords as $row) {
            if ((string) ($row['owner_id'] ?? '') !== $ownerId) {
                continue;
            }

            $records[] = $this->normalizeRecord($row, $period, $metric);
        }

        return [
            'period' => $periodData,
            'metric' => $metric,
            'basis' => $this->basisForMetric($period, $metric),
            'records' => $records,
        ];
    }

    /**
     * @param array<string, string> $selection
     * @param array<string, list<array<string, mixed>>> $data
     * @return array<string, mixed>
     */
    private function aggregate(string $ownerId, array $selection, array $data): array
    {
        $incomeTotal = Money::fromIdr('0');
        $incomeCount = 0;

        foreach ($data['incomes'] as $income) {
            if (
                (string) ($income['owner_id'] ?? '') !== $ownerId
                || !$this->incomeMatches($income, $selection)
            ) {
                continue;
            }

            $incomeTotal = $incomeTotal->add($this->money($income, 'amount'));
            $incomeCount++;
        }

        $actualSpending = Money::fromIdr('0');
        $netCashFlow = Money::fromIdr('0');
        $actualSpendingCount = 0;
        $netCashFlowCount = 0;
        $categoryTotals = [];

        foreach ($data['transactions'] as $transaction) {
            if (
                (string) ($transaction['owner_id'] ?? '') !== $ownerId
                || ($transaction['status'] ?? null) !== 'posted'
                || !$this->dateMatches((string) ($transaction['date'] ?? ''), $selection)
            ) {
                continue;
            }

            $type = $transaction['transaction_type'] ?? null;
            $amount = $this->money($transaction, 'amount');

            if ($type === 'expense') {
                $actualSpending = $actualSpending->add($amount);
                $actualSpendingCount++;
                $netCashFlow = $netCashFlow->subtract($amount);
                $netCashFlowCount++;
                $category = (string) ($transaction['category'] ?? '');
                $categoryTotals[$category] ??= ['amount' => Money::fromIdr('0'), 'count' => 0];
                $categoryTotals[$category]['amount'] = $categoryTotals[$category]['amount']->add($amount);
                $categoryTotals[$category]['count']++;
            } elseif ($type === 'income' || $type === 'rental_deposit_receipt') {
                $netCashFlow = $netCashFlow->add($amount);
                $netCashFlowCount++;
            } elseif ($type === 'rental_deposit_refund') {
                $netCashFlow = $netCashFlow->subtract($amount);
                $netCashFlowCount++;
            }
        }

        $budgetItems = [];
        $plannedTotal = Money::fromIdr('0');
        $plannedCount = 0;

        foreach ($data['budgets'] as $item) {
            if (
                (string) ($item['owner_id'] ?? '') !== $ownerId
                || !$this->monthMatches((string) ($item['year_month'] ?? ''), $selection)
            ) {
                continue;
            }

            $itemId = (string) ($item['id'] ?? '');
            $budgetItems[$itemId] = [
                'month' => (string) $item['year_month'],
                'actual' => Money::fromIdr('0'),
            ];
            $plannedTotal = $plannedTotal->add($this->money($item, 'planned_amount'));
            $plannedCount++;
        }

        $budgetActual = Money::fromIdr('0');
        $budgetActualCount = 0;

        foreach ($data['budget_transactions'] as $transaction) {
            $lineItemId = (string) ($transaction['budget_line_item_id'] ?? '');

            if (
                (string) ($transaction['owner_id'] ?? '') !== $ownerId
                || ($transaction['status'] ?? null) !== 'posted'
                || ($transaction['transaction_type'] ?? null) !== 'expense'
                || !isset($budgetItems[$lineItemId])
                || substr((string) ($transaction['date'] ?? ''), 0, 7) !== $budgetItems[$lineItemId]['month']
            ) {
                continue;
            }

            $amount = $this->money($transaction, 'amount');
            $budgetItems[$lineItemId]['actual'] = $budgetItems[$lineItemId]['actual']->add($amount);
            $budgetActual = $budgetActual->add($amount);
            $budgetActualCount++;
        }

        $billsTotal = Money::fromIdr('0');
        $billCount = 0;

        foreach ($data['bills'] as $bill) {
            if (
                (string) ($bill['owner_id'] ?? '') !== $ownerId
                || !$this->billMatches($bill, $selection)
            ) {
                continue;
            }

            $billCount++;

            if ($selection['bill_basis'] === 'payment_date' && $bill['actual_amount'] !== null) {
                $billsTotal = $billsTotal->add($this->money($bill, 'actual_amount'));
            }
        }

        $snapshots = [];

        foreach ($data['snapshots'] as $snapshot) {
            if (
                (string) ($snapshot['owner_id'] ?? '') !== $ownerId
                || !$this->dateMatches((string) ($snapshot['snapshot_date'] ?? ''), $selection)
            ) {
                continue;
            }

            $snapshots[] = [
                'id' => (string) $snapshot['id'],
                'date' => (string) $snapshot['snapshot_date'],
                'description' => (string) ($snapshot['account_name'] ?? 'Account snapshot'),
                'amount' => (string) $snapshot['reported_balance'],
                'calculated_amount' => $snapshot['calculated_balance'] === null
                    ? null
                    : (string) $snapshot['calculated_balance'],
                'difference' => $snapshot['difference'] === null ? null : (string) $snapshot['difference'],
                'review_status' => (string) $snapshot['review_status'],
            ];
        }

        $categories = [];

        foreach ($categoryTotals as $category => $values) {
            $categories[] = [
                'category' => $category,
                'amount' => (string) $values['amount'],
                'count' => $values['count'],
                'basis' => 'transaction_date',
            ];
        }

        usort($categories, static fn (array $left, array $right): int => strcmp($left['category'], $right['category']));

        $contributionTotal = Money::fromIdr('0');
        $contributionCategories = [];
        $contributionCount = 0;
        foreach ($data['contributions'] as $contribution) {
            if ((string) ($contribution['owner_id'] ?? '') !== $ownerId
                || !$this->dateMatches((string) ($contribution['date'] ?? ''), $selection)) {
                continue;
            }
            $amount = $this->money($contribution, 'amount');
            $category = (string) $contribution['category'];
            $contributionTotal = $contributionTotal->add($amount);
            $contributionCategories[$category] ??= Money::fromIdr('0');
            $contributionCategories[$category] = $contributionCategories[$category]->add($amount);
            $contributionCount++;
        }
        ksort($contributionCategories);
        $givingCategories = [];
        foreach ($contributionCategories as $category => $amount) {
            $givingCategories[] = ['category' => $category, 'amount' => (string) $amount];
        }

        return [
            'income' => [
                'amount' => (string) $incomeTotal,
                'count' => $incomeCount,
                'basis' => $selection['income_basis'],
            ],
            'actual_spending' => [
                'amount' => (string) $actualSpending,
                'count' => $actualSpendingCount,
                'basis' => 'transaction_date',
            ],
            'budget' => [
                'planned_amount' => (string) $plannedTotal,
                'actual_amount' => (string) $budgetActual,
                'variance' => (string) $plannedTotal->subtract($budgetActual),
                'planned_count' => $plannedCount,
                'actual_count' => $budgetActualCount,
                'basis' => 'budget_month',
            ],
            'net_cash_flow' => [
                'amount' => (string) $netCashFlow,
                'count' => $netCashFlowCount,
                'basis' => 'transaction_date',
            ],
            'bills' => [
                'amount' => $selection['bill_basis'] === 'payment_date' ? (string) $billsTotal : null,
                'amount_available' => $selection['bill_basis'] === 'payment_date',
                'count' => $billCount,
                'basis' => $selection['bill_basis'],
            ],
            'category_spending' => $categories,
            'contributions' => [
                'amount' => (string) $contributionTotal, 'count' => $contributionCount,
                'basis' => 'contribution_date', 'categories' => $givingCategories,
            ],
            'snapshots' => [
                'basis' => 'snapshot_date',
                'count' => count($snapshots),
                'records' => $snapshots,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeRecord(array $row, ReportPeriod $period, string $metric): array
    {
        if ($metric === 'contributions') {
            return [
                'id' => (string) $row['id'], 'date' => (string) $row['date'],
                'description' => ucfirst((string) $row['category']) . ' contribution',
                'amount' => (string) $row['amount'], 'category' => (string) $row['category'],
                'basis' => 'contribution_date',
            ];
        }
        if ($metric === 'income') {
            $date = $period->incomeBasis === 'earning_period'
                ? (string) $row['earning_period']
                : (string) $row['received_date'];

            return [
                'id' => (string) $row['id'],
                'date' => $date,
                'description' => (string) ($row['source_name'] ?? ucfirst((string) $row['income_type']) . ' income'),
                'amount' => (string) $row['amount'],
                'basis' => $period->incomeBasis,
            ];
        }

        if (in_array($metric, ['actual_spending', 'category_spending', 'net_cash_flow', 'budget_actual'], true)) {
            $amount = $this->money($row, 'amount');

            if (
                $metric === 'net_cash_flow'
                && in_array($row['transaction_type'], ['expense', 'rental_deposit_refund'], true)
            ) {
                $amount = Money::fromIdr('0')->subtract($amount);
            }

            $record = [
                'id' => (string) $row['id'],
                'date' => (string) $row['date'],
                'description' => (string) ($row['category'] ?? ucfirst((string) $row['transaction_type'])),
                'amount' => (string) $amount,
                'category' => (string) ($row['category'] ?? ''),
                'basis' => $metric === 'budget_actual' ? 'budget_month' : 'transaction_date',
            ];

            if (
                $metric === 'net_cash_flow'
                && in_array($row['transaction_type'], ['rental_deposit_receipt', 'rental_deposit_refund'], true)
            ) {
                $record['transaction_type'] = $row['transaction_type'];
                $label = $row['transaction_type'] === 'rental_deposit_receipt'
                    ? 'Rental deposit receipt (liability)'
                    : 'Rental deposit refund (liability)';
                $record['description'] = $label . ': ' . $record['description'];
            }

            return $record;
        }

        if ($metric === 'budget_planned') {
            return [
                'id' => (string) $row['id'],
                'date' => (string) $row['year_month'],
                'description' => (string) $row['name'],
                'amount' => (string) $row['planned_amount'],
                'category' => (string) $row['category'],
                'basis' => 'budget_month',
            ];
        }

        if ($metric === 'bills') {
            $paymentBasis = $period->billBasis === 'payment_date';

            return [
                'id' => (string) $row['id'],
                'date' => (string) ($paymentBasis ? $row['paid_date'] : $row['due_date']),
                'description' => (string) $row['name'],
                'amount' => $paymentBasis && $row['actual_amount'] !== null
                    ? (string) $row['actual_amount']
                    : null,
                'category' => (string) $row['category'],
                'status' => (string) $row['status'],
                'basis' => $period->billBasis,
            ];
        }

        return [
            'id' => (string) $row['id'],
            'date' => (string) $row['snapshot_date'],
            'description' => (string) $row['account_name'],
            'amount' => (string) $row['reported_balance'],
            'calculated_amount' => $row['calculated_balance'] === null
                ? null
                : (string) $row['calculated_balance'],
            'difference' => $row['difference'] === null ? null : (string) $row['difference'],
            'review_status' => (string) $row['review_status'],
            'basis' => 'snapshot_date',
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function money(array $row, string $field): Money
    {
        $value = $row[$field] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('A saved financial amount is invalid.');
        }

        return Money::fromIdr($value);
    }

    /**
     * @param array<string, mixed> $income
     * @param array<string, string> $selection
     */
    private function incomeMatches(array $income, array $selection): bool
    {
        if ($selection['income_basis'] === 'earning_period') {
            $period = $income['earning_period'] ?? null;

            return is_string($period)
                && $period >= substr($selection['start_date'], 0, 7)
                && $period <= substr($selection['end_date'], 0, 7);
        }

        return $this->dateMatches((string) ($income['received_date'] ?? ''), $selection);
    }

    /**
     * @param array<string, mixed> $bill
     * @param array<string, string> $selection
     */
    private function billMatches(array $bill, array $selection): bool
    {
        $dateField = $selection['bill_basis'] === 'payment_date' ? 'paid_date' : 'due_date';

        if ($selection['bill_basis'] === 'payment_date' && ($bill['status'] ?? null) !== 'paid') {
            return false;
        }

        return $this->dateMatches((string) ($bill[$dateField] ?? ''), $selection);
    }

    /**
     * @param array<string, string> $selection
     */
    private function dateMatches(string $date, array $selection): bool
    {
        return $date >= $selection['start_date'] && $date <= $selection['end_date'];
    }

    /**
     * @param array<string, string> $selection
     */
    private function monthMatches(string $month, array $selection): bool
    {
        return $month >= substr($selection['start_date'], 0, 7)
            && $month <= substr($selection['end_date'], 0, 7);
    }

    private function basisForMetric(ReportPeriod $period, string $metric): string
    {
        return match ($metric) {
            'contributions' => 'contribution_date',
            'income' => $period->incomeBasis,
            'budget_planned', 'budget_actual' => 'budget_month',
            'bills' => $period->billBasis,
            'snapshots' => 'snapshot_date',
            default => 'transaction_date',
        };
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new ReportValidationException($field, 'The requested report identifier is invalid.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
