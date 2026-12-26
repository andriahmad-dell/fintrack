<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Reports;

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Persistence\ReportRepository;
use PHPUnit\Framework\TestCase;

final class ReportTotalsTest extends TestCase
{
    public function testContributionTotalsDoNotAddAnotherCashMovement(): void
    {
        $repository = $this->createMock(ReportRepository::class);
        $repository->method('findOrCreatePeriod')->willReturn(new ReportPeriod(
            '77',
            '42',
            'monthly',
            '2026-05-01',
            '2026-05-31',
            'source_specific',
            'earning_period',
            'due_date'
        ));
        $data = $this->emptyData();
        $data['transactions'] = [$this->transaction('1', '42', 'expense', 'posted', '300', '2026-05-01', 'Giving')];
        $data['contributions'] = [
            ['id' => '1', 'owner_id' => '42', 'category' => 'zakat', 'amount' => '300', 'date' => '2026-05-01'],
            ['id' => '2', 'owner_id' => '43', 'category' => 'infaq', 'amount' => '700', 'date' => '2026-05-01'],
            ['id' => '3', 'owner_id' => '42', 'category' => 'waqf', 'amount' => '50', 'date' => '2026-06-01'],
        ];
        $repository->method('findReportData')->willReturn($data);
        $report = (new ReportService($repository))->buildReport('42', ['period' => '2026-05']);
        self::assertSame('300', $report['metrics']['contributions']['amount']);
        self::assertSame([['category' => 'zakat', 'amount' => '300']], $report['metrics']['contributions']['categories']);
        self::assertSame('300', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-300', $report['metrics']['net_cash_flow']['amount']);
    }

    public function testDepositLiabilityMovementsAreOnlyIncludedInGeneralNetCashFlow(): void
    {
        $repository = $this->createMock(ReportRepository::class);
        $repository->method('findOrCreatePeriod')->willReturn(new ReportPeriod(
            '77',
            '42',
            'monthly',
            '2026-05-01',
            '2026-05-31',
            'source_specific',
            'earning_period',
            'due_date'
        ));
        $data = $this->emptyData();
        $data['transactions'] = [
            $this->transaction('1', '42', 'rental_deposit_receipt', 'posted', '1000', '2026-05-01', 'Deposit'),
            $this->transaction('2', '42', 'rental_deposit_refund', 'posted', '400', '2026-05-31', 'Refund'),
            $this->transaction('3', '42', 'rental_deposit_receipt', 'void', '900', '2026-05-31', 'Void'),
        ];
        $repository->method('findReportData')->willReturn($data);
        $report = (new ReportService($repository))->buildReport('42', ['period' => '2026-05']);

        self::assertSame('0', $report['metrics']['income']['amount']);
        self::assertSame('0', $report['metrics']['actual_spending']['amount']);
        self::assertSame('600', $report['metrics']['net_cash_flow']['amount']);
        self::assertSame(2, $report['metrics']['net_cash_flow']['count']);
        self::assertSame([], $report['metrics']['category_spending']);
    }

    public function testNetCashFlowDrilldownIdentifiesAndSignsDepositRefund(): void
    {
        $repository = $this->createMock(ReportRepository::class);
        $repository->method('findByOwnerAndId')->willReturn(new ReportPeriod(
            '77',
            '42',
            'monthly',
            '2026-05-01',
            '2026-05-31',
            'source_specific',
            'earning_period',
            'due_date'
        ));
        $repository->method('findRecords')->willReturn([
            $this->transaction('2', '42', 'rental_deposit_refund', 'posted', '400', '2026-05-31', 'Refund'),
        ]);
        $records = (new ReportService($repository))->findRecords('42', '77', 'net_cash_flow')['records'];

        self::assertSame('-400', $records[0]['amount']);
        self::assertSame('rental_deposit_refund', $records[0]['transaction_type']);
    }

    public function testItAppliesReceivedAndPaymentDateSelectionsToCustomRanges(): void
    {
        $repository = $this->createMock(ReportRepository::class);
        $selection = ReportPeriod::parse(
            '2026-05-27..2026-06-03',
            'received_date',
            'payment_date'
        );
        $repository->expects(self::once())
            ->method('findOrCreatePeriod')
            ->with('42', $selection)
            ->willReturn(new ReportPeriod(
                '77',
                '42',
                'range',
                '2026-05-27',
                '2026-06-03',
                'source_specific',
                'received_date',
                'payment_date'
            ));
        $data = $this->emptyData();
        $data['incomes'] = [
            [
                'id' => '1',
                'owner_id' => '42',
                'amount' => '100',
                'earning_period' => '2026-04',
                'received_date' => '2026-05-27',
                'source_name' => 'Received on range start',
            ],
            [
                'id' => '2',
                'owner_id' => '42',
                'amount' => '200',
                'earning_period' => '2026-05',
                'received_date' => '2026-06-04',
                'source_name' => 'Received after range',
            ],
        ];
        $data['bills'] = [
            [
                'id' => '3',
                'owner_id' => '42',
                'name' => 'Paid on range end',
                'due_date' => '2026-05-01',
                'paid_date' => '2026-06-03',
                'actual_amount' => '150',
                'status' => 'paid',
            ],
            [
                'id' => '4',
                'owner_id' => '42',
                'name' => 'Unpaid bill',
                'due_date' => '2026-05-30',
                'paid_date' => null,
                'actual_amount' => null,
                'status' => 'unpaid',
            ],
        ];
        $repository->expects(self::exactly(2))
            ->method('findReportData')
            ->with('42', self::isType('array'))
            ->willReturnOnConsecutiveCalls($data, $this->emptyData());

        $report = (new ReportService($repository))->buildReport('42', [
            'period' => '2026-05-27..2026-06-03',
            'income_basis' => 'received_date',
            'bill_basis' => 'payment_date',
        ]);

        self::assertSame('100', $report['metrics']['income']['amount']);
        self::assertSame('received_date', $report['metrics']['income']['basis']);
        self::assertSame('150', $report['metrics']['bills']['amount']);
        self::assertSame('payment_date', $report['metrics']['bills']['basis']);
        self::assertSame(1, $report['metrics']['bills']['count']);
    }

    public function testItKeepsExactTotalsBasesAndPlannedAmountsSeparateFromCashMovements(): void
    {
        $repository = $this->createMock(ReportRepository::class);
        $selection = ReportPeriod::parse('2026-05');
        $repository->expects(self::once())
            ->method('findOrCreatePeriod')
            ->with('42', $selection)
            ->willReturn(new ReportPeriod(
                '77',
                '42',
                'monthly',
                '2026-05-01',
                '2026-05-31',
                'source_specific',
                'earning_period',
                'due_date'
            ));
        $repository->expects(self::exactly(2))
            ->method('findReportData')
            ->with('42', self::isType('array'))
            ->willReturnOnConsecutiveCalls($this->currentData(), $this->emptyData());

        $report = (new ReportService($repository))->buildReport('42', ['period' => '2026-05']);

        self::assertSame('9000000000000000000', $report['metrics']['income']['amount']);
        self::assertSame('earning_period', $report['metrics']['income']['basis']);
        self::assertSame('6000000000000000009', $report['metrics']['actual_spending']['amount']);
        self::assertSame('2999999999999999991', $report['metrics']['net_cash_flow']['amount']);
        self::assertSame('10000000000000000000', $report['metrics']['budget']['planned_amount']);
        self::assertSame('6000000000000000007', $report['metrics']['budget']['actual_amount']);
        self::assertSame('3999999999999999993', $report['metrics']['budget']['variance']);
        self::assertSame('due_date', $report['metrics']['bills']['basis']);
        self::assertNull($report['metrics']['bills']['amount']);
        self::assertSame(1, $report['metrics']['bills']['count']);
        self::assertSame([
            [
                'category' => 'Groceries',
                'amount' => '6000000000000000007',
                'count' => 1,
                'basis' => 'transaction_date',
            ],
            ['category' => 'Other', 'amount' => '2', 'count' => 1, 'basis' => 'transaction_date'],
        ], $report['metrics']['category_spending']);
        self::assertSame('2026-04-01', $report['comparison']['period']['start_date']);
        self::assertSame('2026-04-30', $report['comparison']['period']['end_date']);
    }

    /**
     * @return array<string, list<array<string, string|null>>>
     */
    private function currentData(): array
    {
        return [
            'incomes' => [[
                'id' => '1',
                'owner_id' => '42',
                'amount' => '9000000000000000000',
                'earning_period' => '2026-05',
                'received_date' => '2026-05-28',
                'source_name' => 'Synthetic salary',
            ]],
            'transactions' => [
                $this->transaction('1', '42', 'income', 'posted', '9000000000000000000', '2026-05-28', 'Salary'),
                $this->transaction(
                    '2',
                    '42',
                    'expense',
                    'posted',
                    '6000000000000000007',
                    '2026-05-12',
                    'Groceries',
                    '31'
                ),
                $this->transaction('3', '42', 'expense', 'posted', '2', '2026-05-20', 'Other'),
                $this->transaction('4', '42', 'transfer', 'posted', '700', '2026-05-21', 'Transfer'),
                $this->transaction('5', '42', 'card_payment', 'posted', '800', '2026-05-22', 'Card payment'),
                $this->transaction('6', '42', 'expense', 'void', '900', '2026-05-23', 'Voided'),
                $this->transaction('7', '43', 'expense', 'posted', '999', '2026-05-24', 'Other owner'),
            ],
            'bills' => [
                [
                    'id' => '8',
                    'owner_id' => '42',
                    'name' => 'Synthetic bill',
                    'due_date' => '2026-05-30',
                    'paid_date' => null,
                    'amount_due' => '100',
                    'actual_amount' => null,
                    'status' => 'unpaid',
                ],
                [
                    'id' => '9',
                    'owner_id' => '43',
                    'name' => 'Other owner bill',
                    'due_date' => '2026-05-30',
                    'paid_date' => null,
                    'amount_due' => '500',
                    'actual_amount' => null,
                    'status' => 'unpaid',
                ],
            ],
            'budgets' => [[
                'id' => '31',
                'owner_id' => '42',
                'budget_id' => '21',
                'year_month' => '2026-05',
                'name' => 'Synthetic groceries',
                'category' => 'Groceries',
                'planned_amount' => '10000000000000000000',
            ]],
            'budget_transactions' => [
                $this->budgetTransaction('2', '42', '31', 'expense', 'posted', '6000000000000000007', '2026-05-12'),
                $this->budgetTransaction('7', '43', '31', 'expense', 'posted', '999', '2026-05-24'),
                $this->budgetTransaction('10', '42', '31', 'expense', 'void', '500', '2026-05-24'),
            ],
            'snapshots' => [[
                'id' => '11',
                'owner_id' => '42',
                'snapshot_date' => '2026-05-31',
                'reported_balance' => '2000',
                'calculated_balance' => '1900',
                'difference' => '100',
                'review_status' => 'unreviewed',
            ]],
            'contributions' => [],
        ];
    }

    /**
     * @return array<string, list<array<string, string|null>>>
     */
    private function emptyData(): array
    {
        return [
            'incomes' => [],
            'transactions' => [],
            'bills' => [],
            'budgets' => [],
            'budget_transactions' => [],
            'snapshots' => [],
            'contributions' => [],
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function transaction(
        string $id,
        string $ownerId,
        string $type,
        string $status,
        string $amount,
        string $date,
        string $category,
        ?string $lineItemId = null
    ): array {
        return [
            'id' => $id,
            'owner_id' => $ownerId,
            'transaction_type' => $type,
            'status' => $status,
            'amount' => $amount,
            'date' => $date,
            'category' => $category,
            'budget_line_item_id' => $lineItemId,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function budgetTransaction(
        string $id,
        string $ownerId,
        string $lineItemId,
        string $type,
        string $status,
        string $amount,
        string $date
    ): array {
        return [
            'id' => $id,
            'owner_id' => $ownerId,
            'budget_line_item_id' => $lineItemId,
            'transaction_type' => $type,
            'status' => $status,
            'amount' => $amount,
            'date' => $date,
        ];
    }
}
