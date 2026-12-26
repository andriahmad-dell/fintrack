<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionChange;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Http\Controllers\BillController;
use FinTrack\Http\Router;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\AccountRepository;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\SalaryComponentPdo;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RecordCorrectionTest extends TestCase
{
    public function testReviewAvailabilityQueriesKeepOwnerAndDependencyChecks(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $database = new Database($pdo);
        (new SalaryRepository($database))->findForPeriod('42', '2026-05');
        (new OtherIncomeRepository($database))->findForPeriod('42', '2026-05', 'earning_period');
        (new BillRepository($database))->findForMonth('42', '2026-05');
        self::assertCount(3, $pdo->executed);
        foreach (array_slice($pdo->executed, 0, 2) as $statement) {
            self::assertSame('42', $statement['parameters'][':owner_id']);
            foreach (['payslip_reviews', 'rental_charges', 'rental_movements', 'transaction_id IS NULL', "approval_status = 'approved'"] as $dependency) {
                self::assertStringContainsString($dependency, $statement['sql']);
            }
        }
        self::assertSame('42', $pdo->executed[2]['parameters'][':owner_id']);
        self::assertStringContainsString('FROM rental_costs', $pdo->executed[2]['sql']);
        self::assertStringContainsString('rc.owner_id = b.owner_id', $pdo->executed[2]['sql']);
    }

    public function testReportQueriesExcludeVoidIncomeAndCancelledBillsForBothPeriodBases(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new ReportRepository(new Database($pdo));
        foreach (['earning_period', 'received_date'] as $incomeBasis) {
            foreach (['due_date', 'payment_date'] as $billBasis) {
                $selection = ['start_date' => '2026-01-01', 'end_date' => '2026-01-31',
                    'income_basis' => $incomeBasis, 'bill_basis' => $billBasis];
                $repository->findRecords('42', $selection, 'income');
                $repository->findRecords('42', $selection, 'bills');
            }
        }
        $queries = array_column($pdo->executed, 'sql');
        self::assertCount(8, $queries);
        foreach ($queries as $query) {
            if (str_contains($query, 'FROM income_records')) {
                self::assertStringContainsString("status = 'active'", $query);
            } elseif (str_contains($query, 'FROM bills')) {
                self::assertMatchesRegularExpression("/status (?:<> 'cancelled'|= 'paid')/", $query);
            }
        }
    }

    public function testVoidedIncomeRemainsInHistoryExcludedFromTotalsAndPreservesLedger(): void
    {
        foreach (['salary', 'other'] as $type) {
            $salary = new SalaryComponentPdo();
            $salary->salary['income_type'] = $type;
            $salary->salary['received_date'] = '2026-05-25';
            if ($type === 'other') {
                $salary->components = [];
            }
            $reportPdo = new CorrectionReportPdo($salary, new ProgressCorrectionPdo());
            $report = $this->correctionReport($reportPdo);
            $query = ['period' => '2026-05', 'income_basis' => 'received_date', 'bill_basis' => 'due_date'];
            $before = $report->buildReport('42', $query)['metrics'];
            $database = new Database($salary);
            $components = $salary->components;
            $ledger = $reportPdo->ledger;
            if ($type === 'salary') {
                $repository = new SalaryRepository($database);
                $repository->void('42', '12');
                $history = $repository->findForPeriod('42', '2026-05');
            } else {
                $repository = new OtherIncomeRepository($database);
                $repository->change('42', '12', null);
                $history = $repository->findForPeriod('42', '2026-05', 'received_date');
            }
            $after = $report->buildReport('42', $query)['metrics'];

            self::assertCount(1, $history);
            self::assertSame('void', $history[0]->status);
            self::assertSame('12', $history[0]->id);
            self::assertSame($components, $salary->components);
            self::assertSame('80000', $before['income']['amount']);
            self::assertSame('0', $after['income']['amount']);
            self::assertSame(0, $after['income']['count']);
            self::assertSame('-350', $before['net_cash_flow']['amount']);
            self::assertSame($before['net_cash_flow'], $after['net_cash_flow']);
            self::assertSame($ledger, $reportPdo->ledger);
            foreach ($salary->statements as $statement) {
                self::assertFalse(str_starts_with($statement, 'DELETE '));
                self::assertFalse(str_starts_with($statement, 'UPDATE transactions'));
            }
        }
    }

    public function testCancelledBillRemainsInHistoryExcludedFromDueTotalsAndPreservesLedger(): void
    {
        $salary = new SalaryComponentPdo();
        $bill = new ProgressCorrectionPdo();
        $reportPdo = new CorrectionReportPdo($salary, $bill);
        $report = $this->correctionReport($reportPdo);
        $query = ['period' => '2026-05', 'income_basis' => 'earning_period', 'bill_basis' => 'due_date'];
        $before = $report->buildReport('42', $query)['metrics'];
        $repository = new BillRepository(new Database($bill));
        $ledger = $reportPdo->ledger;
        $repository->cancelOccurrence('42', '12');
        $after = $report->buildReport('42', $query)['metrics'];

        $history = $repository->findForMonth('42', '2026-05');
        self::assertCount(1, $history);
        self::assertSame('cancelled', $history[0]->status);
        self::assertSame('2026-05-01', $history[0]->dueDate);
        self::assertSame(1, $before['bills']['count']);
        self::assertSame(0, $after['bills']['count']);
        self::assertSame('-350', $before['net_cash_flow']['amount']);
        self::assertSame($before['net_cash_flow'], $after['net_cash_flow']);
        self::assertSame($ledger, $reportPdo->ledger);
        foreach ($bill->executed as $statement) {
            self::assertFalse(str_starts_with($statement['sql'], 'DELETE '));
            self::assertFalse(str_starts_with($statement['sql'], 'UPDATE transactions'));
        }
    }

    private function correctionReport(CorrectionReportPdo $pdo): ReportService
    {
        $repository = $this->getMockBuilder(ReportRepository::class)
            ->setConstructorArgs([new Database($pdo)])
            ->onlyMethods(['findOrCreatePeriod'])
            ->getMock();
        $repository->method('findOrCreatePeriod')->willReturnCallback(static fn (string $owner, array $selection): ReportPeriod =>
            new ReportPeriod(
                '77',
                $owner,
                $selection['period_type'],
                $selection['start_date'],
                $selection['end_date'],
                $selection['date_basis'],
                $selection['income_basis'],
                $selection['bill_basis']
            ));
        return new ReportService($repository);
    }

    public function testBillCancellationRetainsHistoryAndRejectsLinkedAndForeignRecords(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new BillRepository(new Database($pdo));
        $cancelled = $repository->cancelOccurrence('42', '12');
        self::assertSame('cancelled', $cancelled->statusOn('2099-01-01'));
        self::assertSame('2026-05-01', $cancelled->dueDate);
        self::assertSame(1, $pdo->commits);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('DELETE FROM', $query['sql']);
            self::assertStringNotContainsString('UPDATE transactions', $query['sql']);
        }

        $linked = new ProgressCorrectionPdo();
        $linked->billLinked = true;
        try {
            (new BillRepository(new Database($linked)))->cancelOccurrence('42', '12');
            self::fail('A linked bill must not be cancelled.');
        } catch (HttpException|\FinTrack\Domain\Finance\BillConflictException $exception) {
            self::assertSame('unpaid', $linked->billStatus);
        }
        try {
            $repository->cancelOccurrence('43', '12');
            self::fail('A foreign bill must not be cancelled.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
    }

    public function testBillCorrectionAndAuditFailureAreAtomic(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $values = ['name' => 'Private bill', 'category' => 'Utilities', 'due_date' => '2098-06-02', 'notes' => 'Private note'];
        $updated = (new BillRepository(new Database($pdo)))->correctOccurrence('42', '12', $values);
        self::assertSame('2098-06-02', $updated->dueDate);
        $audits = array_values(array_filter($pdo->executed, static fn (array $q): bool => str_starts_with($q['sql'], 'INSERT INTO record_change_audit')));
        self::assertStringNotContainsString('Private', $audits[0]['parameters'][':after']);
        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new BillRepository(new Database($failing)))->correctOccurrence('42', '12', $values);
            self::fail('The failed audit must roll back the bill change.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('2026-05-01', $failing->billDue);
        self::assertSame(1, $failing->rollbacks);
    }

    public function testBillCancellationRollsBackWhenAuditFails(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->failAudit = true;
        try {
            (new BillRepository(new Database($pdo)))->cancelOccurrence('42', '12');
            self::fail('Cancellation must roll back when auditing fails.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('unpaid', $pdo->billStatus);
        self::assertSame('2026-05-01', $pdo->billDue);
        self::assertNull($pdo->billTransaction);
        self::assertSame(0, $pdo->commits);
        self::assertSame(1, $pdo->rollbacks);
    }

    public function testSettledAndRentalLinkedBillsCannotBeCorrectedOrCancelled(): void
    {
        foreach (['settled', 'ledger', 'rental'] as $case) {
            foreach (['correct', 'cancel'] as $operation) {
                $pdo = new ProgressCorrectionPdo();
                $pdo->billStatus = $case === 'settled' ? 'paid' : 'unpaid';
                $pdo->billTransaction = $case === 'ledger' || $case === 'settled' ? '5' : null;
                $pdo->billLinked = $case === 'rental';
                $before = [$pdo->billStatus, $pdo->billDue, $pdo->billTransaction, $pdo->billLinked];
                $repository = new BillRepository(new Database($pdo));
                try {
                    if ($operation === 'correct') {
                        $repository->correctOccurrence('42', '12', ['name' => 'Bill', 'category' => 'Utilities', 'due_date' => '2027-01-01', 'notes' => null]);
                    } else {
                        $repository->cancelOccurrence('42', '12');
                    }
                    self::fail('The protected bill must remain unchanged.');
                } catch (\FinTrack\Domain\Finance\BillConflictException) {
                    self::assertSame($before, [$pdo->billStatus, $pdo->billDue, $pdo->billTransaction, $pdo->billLinked]);
                }
                self::assertSame(0, $pdo->commits);
                foreach ($pdo->executed as $statement) {
                    self::assertFalse(str_starts_with($statement['sql'], 'UPDATE '));
                    self::assertFalse(str_starts_with($statement['sql'], 'INSERT '));
                }
            }
        }
    }

    public function testBillHttpRejectionsPreserveTheRentalLinkAndRecord(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->billLinked = true;
        $router = new Router();
        (new BillController(new BillService(new BillRepository(new Database($pdo)))))->registerRoutes($router);
        $token = str_repeat('a', 64);
        $context = ['session' => ['user_id' => '42', 'csrf_token' => $token], 'csrf_request_token' => $token, 'body' => []];
        $before = [$pdo->billStatus, $pdo->billDue, $pdo->billTransaction, $pdo->billLinked];
        self::assertSame(409, $router->dispatch('POST', '/bills/12/cancel', $context)->status());
        $context['session']['user_id'] = '43';
        self::assertSame(404, $router->dispatch('POST', '/bills/12/cancel', $context)->status());
        self::assertSame($before, [$pdo->billStatus, $pdo->billDue, $pdo->billTransaction, $pdo->billLinked]);
        self::assertSame(0, $pdo->commits);
    }

    public function testFinancialEffectsAndMinimalAuditForOwnedAndLinkedMovements(): void
    {
        $before = new Contribution('7', '42', 'zakat', '100', '2026-01-02', null, '5', 'created', null, 'Private recipient', 'Private note');
        $after = new Contribution('7', '42', 'zakat', '250', '2026-02-02', null, '5', 'created');
        $change = ContributionChange::correction($before, $after);
        self::assertSame('150', $change['expense_change']);
        self::assertSame('2026-01-02', $change['before_financial']['date']);
        self::assertSame('2026-02-02', $change['after_financial']['date']);
        self::assertArrayNotHasKey('recipient', $change['before_financial']);
        self::assertArrayNotHasKey('notes', $change['before_financial']);
        self::assertSame('-100', ContributionChange::deletion($before)['expense_change']);
        $linked = new Contribution('8', '42', 'infaq', '100', '2026-01-02', null, '6', 'linked');
        self::assertSame('0', ContributionChange::deletion($linked)['expense_change']);
        self::assertStringContainsString('preserved', ContributionChange::deletion($linked)['effect']);
    }

    public function testCorrectionDelegatesToOwnerScopedAtomicRepository(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $record = new Contribution('7', '42', 'zakat', '200', '2026-01-02', null, '5', 'created');
        $repository->expects(self::once())->method('correct')->with('42', '7', self::callback(
            static fn (array $values): bool => $values['amount'] === '200' && $values['category'] === 'zakat'
        ))->willReturn(['record' => $record->toArray(), 'effect' => 'The linked expense was updated.']);
        $result = (new RecordCorrectionService($repository))->correct('42', '7', [
            'category' => 'zakat', 'amount' => '200', 'date' => '2026-01-02',
        ]);
        self::assertSame('200', $result['record']['amount']);
        self::assertStringContainsString('expense', $result['effect']);
    }

    public function testDeletionDelegatesWithoutPretendingExistingCashWasRemoved(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::once())->method('delete')->with('42', '7')
            ->willReturn(['effect' => 'The existing linked expense was preserved.']);
        self::assertStringContainsString('preserved', (new RecordCorrectionService($repository))->delete('42', '7')['effect']);
    }

    public function testProgressCorrectionAndDeletionAuditAtomicallyWithoutChangingTransactions(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->goalStatus = 'archived';
        $repository = new GoalRepository(new Database($pdo));
        $result = $repository->correctEntry('42', '7', '2026-03-01', '250');
        self::assertSame('150', $result['progress_change']);
        self::assertSame('5', $result['record']['transaction_id']);
        self::assertSame(1, $pdo->commits);
        self::assertStringContainsString('owner_id = :owner AND id = :id FOR UPDATE', $pdo->executed[0]['sql']);
        self::assertSame('42', $pdo->executed[1]['parameters'][':owner']);
        self::assertStringStartsWith('INSERT INTO goal_progress_audit', $pdo->executed[2]['sql']);
        $after = json_decode($pdo->executed[2]['parameters'][':after'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('250', $after['amount']);
        self::assertSame('5', $after['transaction_id']);
        self::assertArrayNotHasKey('notes', $after);
        $result = $repository->deleteEntry('42', '7');
        self::assertSame('-100', $result['progress_change']);
        self::assertSame(2, $pdo->commits);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('UPDATE transactions', $query['sql']);
            self::assertStringNotContainsString('DELETE FROM transactions', $query['sql']);
        }
    }

    public function testProgressAuditFailureRollsBackAndForeignEntryIsNotFound(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->failAudit = true;
        $repository = new GoalRepository(new Database($pdo));
        try {
            $repository->correctEntry('42', '7', '2026-03-01', '250');
            self::fail('Audit failure must roll back the correction.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame(1, $pdo->rollbacks);
        self::assertSame(0, $pdo->commits);
        try {
            $repository->deleteEntry('43', '7');
            self::fail('A foreign entry must not be deleted.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(2, $pdo->rollbacks);
        self::assertSame(0, $pdo->commits);
    }

    public function testArchivedGoalRejectsEditsAndNewProgressAndForeignGoalIsHidden(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->goalStatus = 'archived';
        $repository = new GoalRepository(new Database($pdo));

        foreach ([
            static fn () => $repository->update('42', '8', 'New name', '300', '2027-01-01'),
            static fn () => $repository->addEntry('42', '8', '2026-03-01', '50', null),
        ] as $mutation) {
            try {
                $mutation();
                self::fail('Archived goals cannot be edited or receive progress.');
            } catch (HttpException $exception) {
                self::assertSame(409, $exception->statusCode());
            }
        }

        try {
            $repository->archive('43', '8');
            self::fail('A foreign goal must not be archived.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(0, $pdo->commits);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('UPDATE goals', $query['sql']);
            self::assertStringNotContainsString('INSERT INTO goal_progress_entries', $query['sql']);
        }
    }

    public function testGoalArchiveAuditsMinimalContextAndRollsBackOnAuditFailure(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new GoalRepository(new Database($pdo));
        $archived = $repository->archive('42', '8');
        self::assertSame('archived', $archived->status);
        self::assertSame(1, $pdo->commits);
        $audit = array_values(array_filter(
            $pdo->executed,
            static fn (array $query): bool => str_starts_with($query['sql'], 'INSERT INTO record_change_audit')
        ))[0]['parameters'];
        self::assertSame('archived', $audit[':action']);
        self::assertStringNotContainsString('Private goal', $audit[':before']);
        self::assertSame('active', json_decode($audit[':before'], true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertSame('archived', json_decode($audit[':after'], true, flags: JSON_THROW_ON_ERROR)['status']);

        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new GoalRepository(new Database($failing)))->archive('42', '8');
            self::fail('Audit failure must roll back archival.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('active', $failing->goalStatus);
        self::assertSame(1, $failing->rollbacks);
        self::assertSame(0, $failing->commits);
    }

    public function testAccountArchivalPreservesFinancialAnchorsAndAuditFailureRollsBack(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new AccountRepository(new Database($pdo));
        $account = $repository->updateAccount('42', '10', ['status' => 'archived']);
        self::assertSame('archived', $account->status);
        self::assertSame('1000', $account->openingBalance);
        $audit = array_values(array_filter(
            $pdo->executed,
            static fn (array $query): bool => str_starts_with($query['sql'], 'INSERT INTO record_change_audit')
        ))[0]['parameters'];
        self::assertStringNotContainsString('Private account', $audit[':before']);
        self::assertStringNotContainsString('1234', $audit[':before']);
        self::assertSame('1000', json_decode($audit[':after'], true, flags: JSON_THROW_ON_ERROR)['opening_balance']);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('UPDATE transactions', $query['sql']);
            self::assertStringNotContainsString('DELETE FROM', $query['sql']);
        }

        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new AccountRepository(new Database($failing)))->updateAccount('42', '10', ['status' => 'archived']);
            self::fail('Audit failure must roll back account archival.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('active', $failing->accountStatus);
        self::assertSame(1, $failing->rollbacks);
        self::assertSame(0, $failing->commits);
    }

    public function testBudgetArchivePreservesLinkedActualsAndRollsBackWithFailedAudit(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new BudgetRepository(new Database($pdo));
        $budget = $repository->archive('42', '22');
        self::assertNotNull($budget);
        self::assertSame('archived', $budget->status);
        self::assertSame('300', (string) $budget->actualAmount('31'));
        self::assertSame('700', (string) $budget->variance('31'));
        self::assertSame('90', $budget->actualValues()[0]['id']);
        $audit = array_values(array_filter(
            $pdo->executed,
            static fn (array $query): bool => str_starts_with($query['sql'], 'INSERT INTO record_change_audit')
        ))[0]['parameters'];
        self::assertSame('budget', $audit[':type']);
        self::assertStringNotContainsString('Private budget line', $audit[':before']);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('UPDATE transactions', $query['sql']);
            self::assertStringNotContainsString('DELETE FROM', $query['sql']);
        }
        self::assertNull($repository->archive('43', '22'));
        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new BudgetRepository(new Database($failing)))->archive('42', '22');
            self::fail('Audit failure must roll back budget archival.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('active', $failing->budgetStatus);
        self::assertSame(1, $failing->rollbacks);
        self::assertSame(0, $failing->commits);
    }

    public function testArchivedBudgetRejectsEditsAndNewAssignments(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->budgetStatus = 'archived';
        try {
            (new BudgetRepository(new Database($pdo)))->update('42', '22', [[
                'id' => '31', 'name' => 'Private budget line', 'category' => 'Household', 'planned_amount' => '1500',
            ]]);
            self::fail('An archived budget must reject planned-value edits.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        try {
            (new AccountRepository(new Database($pdo)))->createTransaction('42', [
                'account_id' => null, 'counter_account_id' => null, 'budget_line_item_id' => '31',
            ]);
            self::fail('An archived budget must reject new transaction assignments.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        self::assertSame('1000', $pdo->budgetAmount);
        self::assertSame(0, $pdo->commits);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('UPDATE budget_line_items', $query['sql']);
            self::assertStringNotContainsString('INSERT INTO transactions', $query['sql']);
        }
    }

    public function testRetiringBudgetLinePreservesActualsAndRejectsFutureChanges(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new BudgetRepository(new Database($pdo));
        self::assertNull($repository->retireLine('43', '22', '31'));
        try {
            $repository->retireLine('42', '22', '999');
            self::fail('A foreign or missing budget line must not be retired.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $budget = $repository->retireLine('42', '22', '31');
        self::assertNotNull($budget);
        self::assertSame('retired', $budget->lineItems()[0]['status']);
        self::assertSame('300', (string) $budget->actualAmount('31'));
        self::assertSame('700', (string) $budget->variance('31'));
        self::assertSame('90', $budget->actualValues()[0]['id']);
        try {
            $repository->update('42', '22', [['id' => '31', 'name' => 'Private budget line',
                'category' => 'Household', 'planned_amount' => '1500']]);
            self::fail('A retired line cannot be edited.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        try {
            (new AccountRepository(new Database($pdo)))->createTransaction('42', [
                'account_id' => null, 'counter_account_id' => null, 'budget_line_item_id' => '31',
            ]);
            self::fail('A retired line cannot receive a new assignment.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new BudgetRepository(new Database($failing)))->retireLine('42', '22', '31');
            self::fail('Audit failure must roll back retirement.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('active', $failing->lineStatus);
        self::assertSame(1, $failing->rollbacks);
    }

    public function testBudgetCorrectionAuditsPlannedChangesWithoutChangingActuals(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $repository = new BudgetRepository(new Database($pdo));
        $items = [['id' => '31', 'name' => 'Private budget line', 'category' => 'Household', 'planned_amount' => '1500']];
        $budget = $repository->update('42', '22', $items);
        self::assertNotNull($budget);
        self::assertSame('300', (string) $budget->actualAmount('31'));
        self::assertSame('1200', (string) $budget->variance('31'));
        $audit = array_values(array_filter(
            $pdo->executed,
            static fn (array $query): bool => str_starts_with($query['sql'], 'INSERT INTO record_change_audit')
        ))[0]['parameters'];
        self::assertSame('1000', json_decode($audit[':before'], true, flags: JSON_THROW_ON_ERROR)['line_items'][0]['planned_amount']);
        self::assertSame('1500', json_decode($audit[':after'], true, flags: JSON_THROW_ON_ERROR)['line_items'][0]['planned_amount']);

        $failing = new ProgressCorrectionPdo();
        $failing->failAudit = true;
        try {
            (new BudgetRepository(new Database($failing)))->update('42', '22', $items);
            self::fail('Audit failure must roll back budget correction.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('1000', $failing->budgetAmount);
        self::assertSame(1, $failing->rollbacks);
        self::assertSame(0, $failing->commits);
    }

    public function testArchivedAccountsCannotReceiveNewMovementsOrSnapshots(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->accountStatus = 'archived';
        $repository = new AccountRepository(new Database($pdo));
        foreach ([
            ['account_id' => '10', 'counter_account_id' => null],
            ['account_id' => '11', 'counter_account_id' => '10'],
        ] as $values) {
            try {
                $repository->createTransaction('42', $values);
                self::fail('An archived account cannot be used for a new movement.');
            } catch (HttpException $exception) {
                self::assertSame(422, $exception->statusCode());
            }
        }
        try {
            $repository->createSnapshot('42', '10', '2026-05-01', '1000', static fn () => []);
            self::fail('An archived account cannot receive a new snapshot.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('INSERT INTO transactions', $query['sql']);
            self::assertStringNotContainsString('INSERT INTO balance_snapshots', $query['sql']);
        }
    }

    public function testBillSettlementRejectsAnArchivedPaymentAccountBeforePosting(): void
    {
        $pdo = new ProgressCorrectionPdo();
        $pdo->accountStatus = 'archived';
        try {
            (new BillRepository(new Database($pdo)))->settle('42', '12', [
                'actual_amount' => '100', 'paid_date' => '2026-05-01', 'payment_account_id' => '10',
                'payment_method' => null, 'notes' => null,
            ]);
            self::fail('An archived account cannot be used for a bill settlement.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbacks);
        foreach ($pdo->executed as $query) {
            self::assertStringNotContainsString('INSERT INTO transactions', $query['sql']);
            self::assertStringNotContainsString('UPDATE bills', $query['sql']);
        }
    }
}

final class ProgressCorrectionPdo extends PDO
{
    public array $executed = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    public bool $failAudit = false;
    public string $goalStatus = 'active';
    public string $accountStatus = 'active';
    public string $budgetStatus = 'active';
    public string $budgetAmount = '1000';
    public string $lineStatus = 'active';
    public string $billStatus = 'unpaid';
    public string $billDue = '2026-05-01';
    public bool $billLinked = false;
    public ?string $billTransaction = null;
    private array $snapshot = [];
    private bool $active = false;

    public function __construct()
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ProgressCorrectionStatement($this, $query);
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function beginTransaction(): bool
    {
        $this->snapshot = [$this->goalStatus, $this->accountStatus, $this->budgetStatus, $this->budgetAmount, $this->lineStatus, $this->billStatus, $this->billDue];
        return $this->active = true;
    }

    public function commit(): bool
    {
        $this->commits++;
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->rollbacks++;
        [$this->goalStatus, $this->accountStatus, $this->budgetStatus, $this->budgetAmount, $this->lineStatus, $this->billStatus, $this->billDue] = $this->snapshot;
        $this->active = false;
        return true;
    }
}

final class ProgressCorrectionStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private ProgressCorrectionPdo $pdo, private string $sql)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->executed[] = ['sql' => $this->sql, 'parameters' => $this->parameters];
        if ($this->pdo->failAudit && (
            str_starts_with($this->sql, 'INSERT INTO goal_progress_audit')
            || str_starts_with($this->sql, 'INSERT INTO record_change_audit')
        )) {
            throw new RuntimeException('Audit write failed.');
        }
        if (str_starts_with($this->sql, 'UPDATE goals SET status')) {
            $this->pdo->goalStatus = $this->parameters[':status'];
        }
        if (str_starts_with($this->sql, 'UPDATE accounts SET') && isset($this->parameters[':status'])) {
            $this->pdo->accountStatus = $this->parameters[':status'];
        }
        if (str_starts_with($this->sql, 'UPDATE monthly_budgets SET status')) {
            $this->pdo->budgetStatus = $this->parameters[':status'];
        }
        if (str_starts_with($this->sql, 'UPDATE bills SET')) {
            $this->pdo->billStatus = $this->parameters[':status'];
            $this->pdo->billDue = $this->parameters[':due_date'] ?? $this->pdo->billDue;
        }
        if (str_starts_with($this->sql, 'UPDATE budget_line_items SET status')) {
            $this->pdo->lineStatus = $this->parameters[':status'];
        } elseif (str_starts_with($this->sql, 'UPDATE budget_line_items SET')) {
            $this->pdo->budgetAmount = $this->parameters[':planned_amount'];
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM goal_progress_entries') && ($this->parameters[':owner'] ?? null) === '42') {
            return ['id' => '7', 'owner_id' => '42', 'goal_id' => '8', 'date' => '2026-01-01', 'amount' => '100', 'transaction_id' => '5'];
        }
        if (str_contains($this->sql, 'FROM goals') && ($this->parameters[':owner'] ?? null) === '42') {
            return ['id' => '8', 'owner_id' => '42', 'name' => 'Private goal', 'target_amount' => '500',
                'target_date' => '2027-01-01', 'status' => $this->pdo->goalStatus];
        }
        if (str_contains($this->sql, 'FROM accounts') && ($this->parameters[':owner_id'] ?? null) === '42') {
            $id = $this->parameters[':account_id'] ?? '10';
            $status = $id === '11' ? 'active' : $this->pdo->accountStatus;
            if (isset($this->parameters[':active_status']) && $status !== $this->parameters[':active_status']) {
                return false;
            }
            return ['id' => $id, 'owner_id' => '42', 'name' => 'Private account', 'provider' => null,
                'account_type' => 'bank', 'identifier_masked' => '****1234', 'opening_balance' => '1000',
                'opening_date' => '2026-01-01', 'status' => $status, 'seed_account_key' => null];
        }
        if (str_contains($this->sql, 'FROM monthly_budgets') && ($this->parameters[':owner_id'] ?? null) === '42') {
            return ['id' => '22', 'owner_id' => '42', 'year_month' => '2026-05', 'status' => $this->pdo->budgetStatus];
        }
        if (str_contains($this->sql, 'FROM rental_costs') && ($this->parameters[':bill_id'] ?? null) === '12') {
            return $this->pdo->billLinked ? ['id' => '99'] : false;
        }
        if ((str_contains($this->sql, 'FROM bills AS b') || str_contains($this->sql, 'FROM bills WHERE'))
            && ($this->parameters[':owner_id'] ?? null) === '42') {
            return [
                'id' => '12', 'owner_id' => '42', 'series_id' => null, 'name' => 'Synthetic bill',
                'category' => 'Utilities', 'recurrence' => 'one_time', 'status' => $this->pdo->billStatus,
                'due_date' => $this->pdo->billDue, 'paid_date' => null, 'actual_amount' => null,
                'payment_account_id' => null, 'payment_method' => null, 'transaction_id' => $this->pdo->billTransaction,
                'notes' => null, 'settlement_notes' => null,
            ];
        }
        if (str_contains($this->sql, 'FROM budget_line_items') && ($this->parameters[':owner_id'] ?? null) === '42') {
            if (($this->parameters[':line_item_id'] ?? $this->parameters[':id'] ?? '31') !== '31') {
                return false;
            }
            if (isset($this->parameters[':archived_status']) && (
                $this->pdo->budgetStatus === 'archived' || $this->pdo->lineStatus === 'retired'
            )) {
                return false;
            }
            return ['id' => '31', 'status' => $this->pdo->lineStatus];
        }
        return false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM bills AS b') && isset($this->parameters[':due_start'])) {
            $where = strstr($this->sql, 'WHERE b.owner_id =');
            $row = $this->fetch();
            if ($row === false || $row['due_date'] < $this->parameters[':due_start']
                || $row['due_date'] > $this->parameters[':due_end']
                || (is_string($where) && str_contains($where, "b.status <> 'cancelled'") && $row['status'] === 'cancelled')) {
                return [];
            }
            return [$row];
        }
        if (str_contains($this->sql, 'FROM budget_line_items')) {
            return [[
                'id' => '31', 'owner_id' => '42', 'budget_id' => '22', 'name' => 'Private budget line',
                'category' => 'Household', 'planned_amount' => $this->pdo->budgetAmount,
                'status' => $this->pdo->lineStatus, 'seed_source_key' => null, 'seed_payload_hash' => null,
            ]];
        }
        if (str_contains($this->sql, 'FROM transactions AS t')) {
            return [[
                'id' => '90', 'owner_id' => '42', 'budget_line_item_id' => '31', 'transaction_type' => 'expense',
                'status' => 'posted', 'amount' => '300', 'date' => '2026-05-01',
            ]];
        }
        return [];
    }
}

final class CorrectionReportPdo extends PDO
{
    public array $ledger = [[
        'id' => '90', 'owner_id' => '42', 'transaction_type' => 'expense', 'status' => 'posted',
        'amount' => '350', 'date' => '2026-05-10', 'category' => 'Utilities', 'budget_line_item_id' => null,
    ]];

    public function __construct(public SalaryComponentPdo $salary, public ProgressCorrectionPdo $bill)
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new CorrectionReportStatement($this, $query);
    }
}

final class CorrectionReportStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private CorrectionReportPdo $pdo, private string $sql)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM income_records')) {
            $row = $this->pdo->salary->salary;
            $basis = array_key_exists(':start_month', $this->parameters) ? 'earning_period' : 'received_date';
            $start = $this->parameters[$basis === 'earning_period' ? ':start_month' : ':start_date'];
            $end = $this->parameters[$basis === 'earning_period' ? ':end_month' : ':end_date'];
            if (($this->parameters[':owner_id'] ?? null) !== $row['owner_id']
                || $row[$basis] === null || $row[$basis] < $start || $row[$basis] > $end
                || (str_contains($this->sql, "status = 'active'") && $row['status'] !== 'active')) {
                return [];
            }
            return [$row];
        }
        if (str_contains($this->sql, 'FROM bills WHERE')) {
            $status = $this->pdo->bill->billStatus;
            $date = $this->pdo->bill->billDue;
            if (($this->parameters[':owner_id'] ?? null) !== '42'
                || $date < $this->parameters[':start_date'] || $date > $this->parameters[':end_date']
                || (str_contains($this->sql, "status <> 'cancelled'") && $status === 'cancelled')
                || str_contains($this->sql, "status = 'paid'")) {
                return [];
            }
            return [['id' => '12', 'owner_id' => '42', 'name' => 'Bill', 'category' => 'Utilities',
                'status' => $status, 'due_date' => $date, 'paid_date' => null, 'actual_amount' => null]];
        }
        if (str_contains($this->sql, 'FROM transactions WHERE')) {
            return array_values(array_filter($this->pdo->ledger, fn (array $row): bool =>
                $row['owner_id'] === ($this->parameters[':owner_id'] ?? null)
                && $row['date'] >= $this->parameters[':start_date'] && $row['date'] <= $this->parameters[':end_date']));
        }
        return [];
    }
}
