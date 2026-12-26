<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Persistence\AccountRepository;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Persistence\RecordChangeAudit;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Tests\Support\FailingRecordAuditPdo;
use FinTrack\Tests\Support\RecordAuditMySqlTarget;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RecordAuditWorkflowTest extends TestCase
{
    private const TABLES = [
        'users', 'accounts', 'monthly_budgets', 'budget_line_items', 'income_sources',
        'transactions', 'income_records', 'salary_components', 'balance_snapshots', 'bill_series',
        'bills', 'payslip_reviews', 'rental_properties', 'rental_tenants', 'rental_leases',
        'rental_vacancies', 'rental_charges', 'rental_deposits', 'rental_movements',
        'rental_rent_payments', 'rental_deposit_movements', 'rental_costs', 'rental_cost_allocations',
        'record_change_audit',
    ];

    private ?PDO $pdo = null;
    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_RECORD_AUDIT_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_RECORD_AUDIT_T016_APPROVED') !== '1') {
            self::markTestSkipped('The isolated T016 record-audit batch is not approved and enabled.');
        }
        $this->pdo = RecordAuditMySqlTarget::connect();
        RecordAuditMySqlTarget::assertEmpty($this->pdo);
    }

    /** @return array<string, array{string}> */
    public static function operations(): array
    {
        $operations = [
            'salary-component-add', 'salary-correct', 'salary-void', 'other-income-correct', 'other-income-void',
            'bill-correct', 'bill-cancel', 'rental-property-archive', 'rental-lease-correct',
            'rental-charge-correct', 'rental-charge-cancel', 'rental-deposit-correct', 'rental-deposit-cancel',
            'rental-cost-correct', 'rental-cost-cancel', 'budget-correct', 'budget-archive', 'budget-line-retire',
            'account-correct', 'account-archive', 'account-reactivate',
        ];
        return array_combine($operations, array_map(static fn (string $operation): array => [$operation], $operations));
    }

    #[DataProvider('operations')]
    public function testMutationCommitsWithMinimalOwnerScopedAudit(string $operation): void
    {
        [$fixture, $before] = $this->prepareFixture($operation);
        self::assertNotNull($this->pdo);
        $this->mutate(new Database($this->pdo), $operation, $fixture);
        self::assertFalse($this->pdo->inTransaction());
        $after = $this->snapshot(RecordAuditMySqlTarget::connect());
        $this->assertMutation($before, $after, $fixture);
        $this->assertAudit($before, $after, $fixture);
    }

    #[DataProvider('operations')]
    public function testAuditFailureRollsBackMutationAndHistory(string $operation): void
    {
        [$fixture, $before] = $this->prepareFixture($operation);
        self::assertNotNull($this->pdo);
        $observed = null;
        $fault = new FailingRecordAuditPdo($this->pdo, function (PDO $pdo) use (&$observed): void {
            $observed = $this->snapshot($pdo);
        });
        try {
            $this->mutate(new Database($fault), $operation, $fixture);
            self::fail('An audit-write failure must abort the mutation.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic record audit failure.', $exception->getMessage());
        }
        self::assertTrue($fault->observedTransaction);
        self::assertIsArray($observed);
        $this->assertMutation($before, $observed, $fixture);
        self::assertSame($before['record_change_audit'], $observed['record_change_audit']);
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($before, $this->snapshot(RecordAuditMySqlTarget::connect()));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pdo !== null && $this->owner !== null) {
                $database = new Database($this->pdo);
                foreach (array_reverse(self::TABLES) as $table) {
                    if ($table !== 'users') {
                        $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $this->owner]);
                    }
                }
                $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $this->owner]);
            }
        } finally {
            try {
                if ($this->pdo !== null) {
                    RecordAuditMySqlTarget::assertEmpty(RecordAuditMySqlTarget::connect());
                }
            } finally {
                parent::tearDown();
            }
        }
    }

    /** @return array{array<string, mixed>, array<string, list<array<string, mixed>>>} */
    private function prepareFixture(string $operation): array
    {
        self::assertNotNull($this->pdo);
        $db = new Database($this->pdo);
        $db->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created)',
            ['email' => 'record-audit-owner@example.test', 'status' => 'active', 'created' => '2026-01-01 00:00:00']
        );
        $this->owner = (string) $this->pdo->lastInsertId();
        $owner = $this->owner;
        $accountStatus = $operation === 'account-reactivate' ? 'archived' : 'active';
        $db->execute(
            'INSERT INTO accounts (owner_id, name, account_type, opening_balance, opening_date, status) '
            . 'VALUES (:owner, :name, :type, :balance, :date, :status)',
            ['owner' => $owner, 'name' => 'Synthetic account', 'type' => 'cash', 'balance' => '500',
                'date' => '2020-01-01', 'status' => $accountStatus]
        );
        $account = (string) $this->pdo->lastInsertId();
        $db->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category, account_id) '
            . 'VALUES (:owner, :type, :status, :amount, :date, :category, :account)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '25',
                'date' => '2026-01-10', 'category' => 'Synthetic', 'account' => $account]
        );
        $transaction = (string) $this->pdo->lastInsertId();
        $fixture = ['owner' => $owner, 'account' => $account, 'transaction' => $transaction, 'changes' => []];
        if (str_starts_with($operation, 'salary-') || str_starts_with($operation, 'other-income-')) {
            $type = str_starts_with($operation, 'salary-') ? 'salary' : 'other';
            $db->execute(
                'INSERT INTO income_records (owner_id, income_type, amount, earning_period, received_date, notes) '
                . 'VALUES (:owner, :type, :amount, :period, :received, :notes)',
                ['owner' => $owner, 'type' => $type, 'amount' => '100', 'period' => '2026-01',
                    'received' => '2026-01-15', 'notes' => 'Synthetic private note']
            );
            $fixture['id'] = (string) $this->pdo->lastInsertId();
            if ($type === 'salary') {
                $db->execute(
                    'INSERT INTO salary_components (owner_id, income_record_id, component_type, amount, notes) '
                    . 'VALUES (:owner, :income, :type, :amount, :notes)',
                    ['owner' => $owner, 'income' => $fixture['id'], 'type' => 'base', 'amount' => '100', 'notes' => 'Synthetic private note']
                );
                $fixture['component'] = (string) $this->pdo->lastInsertId();
            }
            $this->incomeExpectations($operation, $fixture);
        } elseif (str_starts_with($operation, 'bill-')) {
            $db->execute(
                'INSERT INTO bills (owner_id, name, category, recurrence, status, due_date, notes) '
                . 'VALUES (:owner, :name, :category, :recurrence, :status, :due, :notes)',
                ['owner' => $owner, 'name' => 'Synthetic bill', 'category' => 'Utilities', 'recurrence' => 'one_time',
                    'status' => 'unpaid', 'due' => '2020-01-01', 'notes' => 'Synthetic private note']
            );
            $fixture['id'] = (string) $this->pdo->lastInsertId();
            $cancel = $operation === 'bill-cancel';
            $fixture += ['type' => 'bill', 'action' => $cancel ? 'cancelled' : 'corrected',
                'before' => ['status' => 'unpaid', 'due_date' => '2020-01-01'],
                'after' => ['status' => $cancel ? 'cancelled' : 'unpaid', 'due_date' => $cancel ? '2020-01-01' : '2020-02-01']];
            $fixture['changes'][] = ['bills', $fixture['id'], $cancel ? ['status' => 'cancelled']
                : ['name' => 'Corrected bill', 'category' => 'Household', 'due_date' => '2020-02-01', 'notes' => 'Corrected private note']];
        } elseif (str_starts_with($operation, 'rental-')) {
            $this->rentalFixture($db, $operation, $fixture);
        } elseif (str_starts_with($operation, 'budget-')) {
            $this->budgetFixture($db, $operation, $fixture);
        } else {
            $status = match ($operation) {
                'account-archive' => 'archived',
                'account-reactivate' => 'active',
                default => 'active',
            };
            $action = match ($operation) {
                'account-archive' => 'archived',
                'account-reactivate' => 'reactivated',
                default => 'corrected',
            };
            $before = ['status' => $accountStatus, 'account_type' => 'cash', 'opening_balance' => '500', 'opening_date' => '2020-01-01'];
            $after = $before;
            $after['status'] = $status;
            $fixture += ['id' => $account, 'type' => 'account', 'action' => $action, 'before' => $before, 'after' => $after];
            $fixture['changes'][] = ['accounts', $account, $action === 'corrected' ? ['name' => 'Corrected account'] : ['status' => $status]];
        }
        RecordChangeAudit::append($db, $owner, 'account', $account, 'corrected', ['status' => 'active'], ['status' => 'active']);
        return [$fixture, $this->snapshot($this->pdo)];
    }

    /** @param array<string, mixed> $fixture */
    private function incomeExpectations(string $operation, array &$fixture): void
    {
        $salary = str_starts_with($operation, 'salary-');
        $add = $operation === 'salary-component-add';
        $void = str_ends_with($operation, '-void');
        $before = ['amount' => '100', 'earning_period' => '2026-01', 'received_date' => '2026-01-15', 'status' => 'active'];
        if ($salary) {
            $before['component_amounts'] = ['100'];
        }
        if ($add) {
            $fixture += ['type' => 'income', 'action' => 'corrected',
                'before' => ['amount' => '100', 'component_amounts' => ['100']],
                'after' => ['amount' => '100', 'component_amounts' => ['100', '5']],
                'added_component' => true];
            return;
        }
        $after = $before;
        if ($void) {
            $after['status'] = 'void';
            $fixture['changes'][] = ['income_records', $fixture['id'], ['status' => 'void']];
        } else {
            $after['amount'] = '150';
            $after['earning_period'] = '2026-02';
            $after['received_date'] = '2026-02-15';
            $fixture['changes'][] = ['income_records', $fixture['id'], ['amount' => '150', 'earning_period' => '2026-02', 'received_date' => '2026-02-15']];
            if ($salary) {
                $after['component_amounts'] = ['150'];
                $fixture['changes'][] = ['salary_components', $fixture['component'], ['amount' => '150', 'notes' => 'Corrected private note']];
            }
        }
        $fixture += ['type' => 'income', 'action' => $void ? 'voided' : 'corrected', 'before' => $before, 'after' => $after];
    }

    /** @param array<string, mixed> $fixture */
    private function budgetFixture(Database $db, string $operation, array &$fixture): void
    {
        $db->execute(
            'INSERT INTO monthly_budgets (owner_id, `year_month`, status) VALUES (:owner, :month, :status)',
            ['owner' => $fixture['owner'], 'month' => '2026-01', 'status' => 'active']
        );
        $budget = (string) $this->pdo->lastInsertId();
        $db->execute(
            'INSERT INTO budget_line_items (owner_id, budget_id, name, category, planned_amount) VALUES (:owner, :budget, :name, :category, :amount)',
            ['owner' => $fixture['owner'], 'budget' => $budget, 'name' => 'Synthetic line', 'category' => 'Household', 'amount' => '100']
        );
        $line = (string) $this->pdo->lastInsertId();
        $db->execute(
            'UPDATE transactions SET budget_line_item_id = :line WHERE owner_id = :owner AND id = :id',
            ['line' => $line, 'owner' => $fixture['owner'], 'id' => $fixture['transaction']]
        );
        $before = ['year_month' => '2026-01', 'status' => 'active',
            'line_items' => [['id' => $line, 'planned_amount' => '100', 'status' => 'active']]];
        $after = $before;
        $action = match ($operation) {
            'budget-archive' => 'archived', 'budget-line-retire' => 'retired', default => 'corrected',
        };
        if ($action === 'archived') {
            $after['status'] = 'archived';
            $fixture['changes'][] = ['monthly_budgets', $budget, ['status' => 'archived']];
        } elseif ($action === 'retired') {
            $after['line_items'][0]['status'] = 'retired';
            $fixture['changes'][] = ['budget_line_items', $line, ['status' => 'retired']];
        } else {
            $after['line_items'][0]['planned_amount'] = '150';
            $fixture['changes'][] = ['budget_line_items', $line, ['name' => 'Corrected line', 'planned_amount' => '150']];
        }
        $fixture += ['id' => $budget, 'line' => $line, 'type' => 'budget', 'action' => $action, 'before' => $before, 'after' => $after];
    }

    /** @param array<string, mixed> $fixture */
    private function rentalFixture(Database $db, string $operation, array &$fixture): void
    {
        $owner = $fixture['owner'];
        $db->execute(
            'INSERT INTO rental_properties (owner_id, property_type, name, occupancy_status) VALUES (:owner, :type, :name, :status)',
            ['owner' => $owner, 'type' => 'house', 'name' => 'Synthetic property', 'status' => 'vacant']
        );
        $property = (string) $this->pdo->lastInsertId();
        $db->execute('INSERT INTO rental_tenants (owner_id, alias) VALUES (:owner, :alias)', ['owner' => $owner, 'alias' => 'Synthetic tenant']);
        $tenant = (string) $this->pdo->lastInsertId();
        $leaseChange = $operation === 'rental-lease-correct';
        $db->execute(
            'INSERT INTO rental_leases (owner_id, property_id, tenant_id, start_date, end_date, rent_amount, payment_frequency, status) '
            . 'VALUES (:owner, :property, :tenant, :start, :end, :amount, :frequency, :status)',
            ['owner' => $owner, 'property' => $property, 'tenant' => $tenant, 'start' => '2020-01-01',
                'end' => $leaseChange ? null : '2021-12-31', 'amount' => '100', 'frequency' => 'monthly',
                'status' => $leaseChange ? 'active' : 'expired']
        );
        $lease = (string) $this->pdo->lastInsertId();
        $fixture += ['property' => $property, 'tenant' => $tenant, 'lease' => $lease];
        if ($operation === 'rental-property-archive') {
            $fixture += ['id' => $property, 'type' => 'rental_property', 'action' => 'archived',
                'before' => ['status' => 'active'], 'after' => ['status' => 'archived']];
            $fixture['changes'][] = ['rental_properties', $property, ['archival_status' => 'archived']];
            return;
        }
        if ($leaseChange) {
            $fixture += ['id' => $lease, 'type' => 'rental_lease', 'action' => 'corrected',
                'before' => ['end_date' => null, 'rent_amount' => '100'],
                'after' => ['end_date' => '2099-12-31', 'rent_amount' => '100']];
            $fixture['changes'][] = ['rental_leases', $lease, ['end_date' => '2099-12-31', 'notes' => 'Corrected private note']];
            return;
        }
        $cancel = str_ends_with($operation, '-cancel');
        if (str_starts_with($operation, 'rental-charge-')) {
            $db->execute(
                'INSERT INTO rental_charges (owner_id, property_id, lease_id, due_date, amount_due, status) VALUES (:owner, :property, :lease, :date, :amount, :status)',
                ['owner' => $owner, 'property' => $property, 'lease' => $lease, 'date' => '2020-01-01', 'amount' => '100', 'status' => 'overdue']
            );
            $id = (string) $this->pdo->lastInsertId();
            $before = ['amount' => '100', 'due_date' => '2020-01-01', 'status' => 'overdue'];
            $after = $cancel ? ['amount' => '100', 'due_date' => '2020-01-01', 'status' => 'cancelled']
                : ['amount' => '150', 'due_date' => '2020-02-01', 'status' => 'overdue'];
            $fixture['changes'][] = ['rental_charges', $id, $cancel ? ['status' => 'cancelled'] : ['amount_due' => '150', 'due_date' => '2020-02-01']];
            $type = 'rental_charge';
        } elseif (str_starts_with($operation, 'rental-deposit-')) {
            $db->execute(
                'INSERT INTO rental_deposits (owner_id, property_id, lease_id, amount, status, notes) VALUES (:owner, :property, :lease, :amount, :status, :notes)',
                ['owner' => $owner, 'property' => $property, 'lease' => $lease, 'amount' => '100', 'status' => 'pending', 'notes' => 'Synthetic private note']
            );
            $id = (string) $this->pdo->lastInsertId();
            $before = ['amount' => '100', 'status' => 'pending'];
            $after = $cancel ? ['amount' => '100', 'status' => 'cancelled'] : ['amount' => '150', 'status' => 'pending'];
            $fixture['changes'][] = ['rental_deposits', $id, $cancel ? ['status' => 'cancelled'] : ['amount' => '150', 'notes' => 'Corrected private note']];
            $type = 'rental_deposit';
        } else {
            $db->execute(
                'INSERT INTO rental_costs (owner_id, property_id, category, amount, incurred_date, notes) VALUES (:owner, :property, :category, :amount, :date, :notes)',
                ['owner' => $owner, 'property' => $property, 'category' => 'Repairs', 'amount' => '100', 'date' => '2020-01-01', 'notes' => 'Synthetic private note']
            );
            $id = (string) $this->pdo->lastInsertId();
            $before = ['amount' => '100', 'incurred_date' => '2020-01-01', 'status' => 'active'];
            $after = $cancel ? ['amount' => '100', 'incurred_date' => '2020-01-01', 'status' => 'cancelled']
                : ['amount' => '150', 'incurred_date' => '2020-02-01', 'status' => 'active'];
            $fixture['changes'][] = ['rental_costs', $id, $cancel ? ['record_status' => 'cancelled']
                : ['category' => 'Maintenance', 'amount' => '150', 'incurred_date' => '2020-02-01', 'notes' => 'Corrected private note']];
            $type = 'rental_cost';
        }
        $fixture += ['id' => $id, 'type' => $type, 'action' => $cancel ? 'cancelled' : 'corrected', 'before' => $before, 'after' => $after];
    }

    /** @param array<string, mixed> $fixture */
    private function mutate(Database $db, string $operation, array $fixture): void
    {
        $owner = $fixture['owner'];
        $id = $fixture['id'];
        $incomeValues = ['amount' => '150', 'earning_period' => '2026-02', 'received_date' => '2026-02-15'];
        $rental = new RentalRepository($db);
        match ($operation) {
            'salary-component-add' => (new SalaryRepository($db))->addComponent($owner, $id, ['component_type' => 'bonus', 'amount' => '5', 'notes' => 'New private note']),
            'salary-correct' => (new SalaryRepository($db))->correct($owner, $id, $incomeValues, [
                ['id' => $fixture['component'], 'component_type' => 'base', 'amount' => '150', 'notes' => 'Corrected private note'],
            ]),
            'salary-void' => (new SalaryRepository($db))->void($owner, $id),
            'other-income-correct' => (new OtherIncomeRepository($db))->change($owner, $id, $incomeValues),
            'other-income-void' => (new OtherIncomeRepository($db))->change($owner, $id, null),
            'bill-correct' => (new BillRepository($db))->correctOccurrence($owner, $id, [
                'name' => 'Corrected bill', 'category' => 'Household', 'due_date' => '2020-02-01', 'notes' => 'Corrected private note',
            ]),
            'bill-cancel' => (new BillRepository($db))->cancelOccurrence($owner, $id),
            'rental-property-archive' => $rental->archiveProperty($owner, $id),
            'rental-lease-correct' => $rental->updateLease(
                $owner,
                $fixture['property'],
                $id,
                $fixture['tenant'],
                '2020-01-01',
                '2099-12-31',
                '100',
                'monthly',
                'active',
                'Corrected private note'
            ),
            'rental-charge-correct' => $rental->changeCharge($owner, $fixture['property'], $id, '2020-02-01', '150'),
            'rental-charge-cancel' => $rental->changeCharge($owner, $fixture['property'], $id, null, null),
            'rental-deposit-correct' => $rental->changeDeposit($owner, $fixture['property'], $id, '150', 'Corrected private note'),
            'rental-deposit-cancel' => $rental->changeDeposit($owner, $fixture['property'], $id, null, null),
            'rental-cost-correct' => $rental->changeCost($owner, $fixture['property'], $id, [
                'category' => 'Maintenance', 'amount' => '150', 'incurred_date' => '2020-02-01', 'notes' => 'Corrected private note',
            ]),
            'rental-cost-cancel' => $rental->changeCost($owner, $fixture['property'], $id, null),
            'budget-correct' => (new BudgetRepository($db))->update($owner, $id, [
                ['id' => $fixture['line'], 'name' => 'Corrected line', 'category' => 'Household', 'planned_amount' => '150'],
            ]),
            'budget-archive' => (new BudgetRepository($db))->archive($owner, $id),
            'budget-line-retire' => (new BudgetRepository($db))->retireLine($owner, $id, $fixture['line']),
            'account-correct' => (new AccountRepository($db))->updateAccount($owner, $id, ['name' => 'Corrected account']),
            'account-archive' => (new AccountRepository($db))->updateAccount($owner, $id, ['status' => 'archived']),
            'account-reactivate' => (new AccountRepository($db))->updateAccount($owner, $id, ['status' => 'active']),
            default => throw new RuntimeException('Unknown record-audit scenario.'),
        };
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function snapshot(PDO $pdo): array
    {
        $snapshot = [];
        foreach (self::TABLES as $table) {
            $key = in_array($table, ['rental_rent_payments', 'rental_deposit_movements'], true) ? 'movement_id' : 'id';
            $rows = $pdo->query('SELECT * FROM `' . $table . '` ORDER BY `' . $key . '`')->fetchAll(PDO::FETCH_ASSOC);
            $snapshot[$table] = array_map(static fn (array $row): array => array_map(
                static fn ($value) => $value === null ? null : (string) $value,
                $row
            ), $rows);
        }
        return $snapshot;
    }

    /** @param array<string, list<array<string, mixed>>> $before
     *  @param array<string, list<array<string, mixed>>> $after
     *  @param array<string, mixed> $fixture
     */
    private function assertMutation(array $before, array $after, array $fixture): void
    {
        foreach ($fixture['changes'] as [$table, $id, $changes]) {
            $found = false;
            foreach ($before[$table] as &$row) {
                if ($row['id'] === $id) {
                    $row = array_replace($row, $changes);
                    $found = true;
                }
            }
            unset($row);
            self::assertTrue($found);
        }
        if (isset($fixture['added_component'])) {
            self::assertCount(count($before['salary_components']) + 1, $after['salary_components']);
            $added = array_pop($after['salary_components']);
            self::assertNotNull($added);
            self::assertSame($fixture['owner'], $added['owner_id']);
            self::assertSame($fixture['id'], $added['income_record_id']);
            self::assertSame('bonus', $added['component_type']);
            self::assertSame('5', $added['amount']);
            self::assertSame('New private note', $added['notes']);
            self::assertNull($added['seed_source_key']);
            self::assertNull($added['seed_payload_hash']);
        }
        unset($before['record_change_audit'], $after['record_change_audit']);
        self::assertSame($before, $after, 'Only the expected financial records may change.');
    }

    /** @param array<string, list<array<string, mixed>>> $before
     *  @param array<string, list<array<string, mixed>>> $after
     *  @param array<string, mixed> $fixture
     */
    private function assertAudit(array $before, array $after, array $fixture): void
    {
        self::assertCount(count($before['record_change_audit']) + 1, $after['record_change_audit']);
        $entry = array_pop($after['record_change_audit']);
        self::assertNotNull($entry);
        self::assertSame($before['record_change_audit'], $after['record_change_audit']);
        self::assertSame($fixture['owner'], $entry['owner_id']);
        self::assertSame($fixture['type'], $entry['record_type']);
        self::assertSame($fixture['id'], $entry['record_id']);
        self::assertSame($fixture['action'], $entry['action']);
        self::assertEquals($fixture['before'], json_decode($entry['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertEquals($fixture['after'], json_decode($entry['after_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertNotEmpty($entry['created_at']);
    }
}
