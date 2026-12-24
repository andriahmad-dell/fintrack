<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Http\Controllers\BillController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\Database;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BillWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdOwners = [];
    private array $createdAccounts = [];
    private array $createdSeries = [];
    private array $createdBills = [];
    private array $createdTransactionNotes = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in local MySQL bill workflow check is disabled.');
        }

        $config = require dirname(__DIR__, 2) . '/src/config/database.php';
        $this->assertSafeTargetAndSchema($config);
        $this->database = Database::connect($config);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            foreach ($this->createdBills as [$ownerId, $billId]) {
                $this->database->execute(
                    'DELETE FROM bills WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $billId]
                );
            }

            foreach ($this->createdTransactionNotes as [$ownerId, $notes]) {
                $this->database->execute(
                    'DELETE FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                    ['owner_id' => $ownerId, 'notes' => $notes]
                );
            }

            foreach ($this->createdSeries as [$ownerId, $seriesId]) {
                $this->database->execute(
                    'DELETE FROM bill_series WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $seriesId]
                );
            }

            foreach ($this->createdAccounts as [$ownerId, $accountId]) {
                $this->database->execute(
                    'DELETE FROM accounts WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $accountId]
                );
            }

            foreach ($this->createdOwners as [$ownerId, $email]) {
                if ($ownerId === '') {
                    $this->database->execute('DELETE FROM users WHERE email = :email', ['email' => $email]);
                } else {
                    $this->database->execute(
                        'DELETE FROM users WHERE id = :id AND email = :email',
                        ['id' => $ownerId, 'email' => $email]
                    );
                }
            }
        }

        parent::tearDown();
    }

    public function testRecurringBillsSettlementAndOwnershipAreAtomicAndOwnerScoped(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner('a', $token);
        $ownerB = $this->createOwner('b', $token);
        $accountA = $this->createAccount($ownerA, 'A', $token);
        $accountB = $this->createAccount($ownerB, 'B', $token);
        $service = new BillService(new BillRepository($database));

        $series = $service->createSeries($ownerA, [
            'name' => 'Synthetic recurring rent ' . $token,
            'category' => 'Housing',
            'recurrence' => 'monthly',
            'anchor_due_date' => '2098-01-31',
            'notes' => 'Initial synthetic series note.',
        ]);
        $this->trackSeries($series->ownerId, $series->id);

        $firstOccurrence = $service->approveNextOccurrence($ownerA, $series->id, '2098-01-31');
        $this->trackBill($firstOccurrence->ownerId, $firstOccurrence->id);
        self::assertSame('2098-01-31', $firstOccurrence->dueDate);
        self::assertSame('monthly', $firstOccurrence->recurrence);

        try {
            $service->approveNextOccurrence($ownerA, $series->id, '2098-01-31');
            self::fail('A retry for an already approved due date created another occurrence.');
        } catch (BillConflictException $exception) {
            self::assertSame('expected_due_date', $exception->field);
        }

        $updatedSeries = $service->updateSeries($ownerA, $series->id, [
            'name' => 'Updated synthetic recurring rent ' . $token,
            'category' => 'Housing',
            'recurrence' => 'quarterly',
            'next_due_date' => '2098-03-15',
            'notes' => 'Updated schedule note.',
        ]);
        self::assertSame('quarterly', $updatedSeries->recurrence);
        self::assertSame('2098-01-31', $updatedSeries->anchorDueDate);
        self::assertSame(31, $updatedSeries->anchorDay);
        self::assertSame('2098-06-30', $updatedSeries->nextDueDateAfterApproval());

        $savedOccurrence = $service->findForMonth($ownerA, '2098-01');
        self::assertCount(1, $savedOccurrence);
        self::assertSame('Synthetic recurring rent ' . $token, $savedOccurrence[0]->name);
        self::assertSame('monthly', $savedOccurrence[0]->recurrence);
        self::assertSame('2098-01-31', $savedOccurrence[0]->dueDate);

        $service->setSeriesStatus($ownerA, $series->id, 'paused');
        try {
            $service->approveNextOccurrence($ownerA, $series->id, '2098-03-15');
            self::fail('A paused bill series created a future occurrence.');
        } catch (BillConflictException $exception) {
            self::assertSame('status', $exception->field);
        }
        $recurringSettlementNotes = 'T039 synthetic recurring settlement ' . $token;
        $this->trackTransactionNotes($ownerA, $recurringSettlementNotes);
        $recurringSettlement = $service->settle($ownerA, $firstOccurrence->id, [
            'actual_amount' => '18000',
            'paid_date' => '2098-02-02',
            'payment_account_id' => $accountA,
            'payment_method' => 'Synthetic bank transfer',
            'notes' => $recurringSettlementNotes,
        ]);
        self::assertSame('paid', $recurringSettlement->status);
        self::assertSame('2098-01-31', $recurringSettlement->dueDate);
        $inactiveSeries = $service->setSeriesStatus($ownerA, $series->id, 'inactive');
        self::assertSame('inactive', $inactiveSeries->status);
        try {
            $service->approveNextOccurrence($ownerA, $series->id, '2098-03-15');
            self::fail('An inactive bill series created a future occurrence.');
        } catch (BillConflictException $exception) {
            self::assertSame('status', $exception->field);
        }

        $overdueBill = $service->createOneTime($ownerA, [
            'name' => 'Synthetic overdue utility ' . $token,
            'category' => 'Utilities',
            'due_date' => '2000-01-31',
            'notes' => 'Preserve this original bill note.',
        ]);
        $this->trackBill($ownerA, $overdueBill->id);
        self::assertSame('overdue', $overdueBill->statusOn(date('Y-m-d')));

        $otherOwnerBill = $service->createOneTime($ownerB, [
            'name' => 'Other owner synthetic utility ' . $token,
            'category' => 'Utilities',
            'due_date' => '2000-01-31',
        ]);
        $this->trackBill($ownerB, $otherOwnerBill->id);

        $ownerAReview = $service->findForMonth($ownerA, '2000-01');
        self::assertCount(1, $ownerAReview);
        self::assertSame($overdueBill->id, $ownerAReview[0]->id);
        self::assertNull($service->findByOwnerAndId($ownerA, $otherOwnerBill->id));

        $router = $this->router($service);
        $csrfToken = str_repeat('d', 64);
        $deniedRead = $router->dispatch(
            'GET',
            '/bills?month=2000-01',
            $this->routeContext($ownerA, $csrfToken, [], ['month' => '2000-01'])
        );
        self::assertSame(200, $deniedRead->status());
        self::assertStringContainsString('Synthetic overdue utility ' . $token, $deniedRead->body());
        self::assertStringNotContainsString('Other owner synthetic utility ' . $token, $deniedRead->body());

        $deniedSettlement = $router->dispatch(
            'POST',
            '/bills/' . $otherOwnerBill->id . '/settlements',
            $this->routeContext($ownerA, $csrfToken, [
                'actual_amount' => '15000',
                'paid_date' => '2098-02-03',
                'payment_account_id' => $accountB,
                'payment_method' => 'Synthetic bank transfer',
                'notes' => 'Denied synthetic attempt ' . $token,
            ])
        );
        self::assertSame(404, $deniedSettlement->status());
        self::assertNull($service->findByOwnerAndId($ownerB, $otherOwnerBill->id)?->transactionId);

        try {
            $service->settle($ownerA, $overdueBill->id, [
                'actual_amount' => '15000',
                'paid_date' => '2098-02-03',
                'payment_account_id' => $accountB,
                'payment_method' => 'Synthetic bank transfer',
                'notes' => 'Rejected foreign account ' . $token,
            ]);
            self::fail('A cross-owner payment account was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertNull($service->findByOwnerAndId($ownerA, $overdueBill->id)?->transactionId);

        $rollbackBill = $service->createOneTime($ownerA, [
            'name' => 'Synthetic rollback bill ' . $token,
            'category' => 'Utilities',
            'due_date' => '2000-02-01',
        ]);
        $this->trackBill($ownerA, $rollbackBill->id);
        $rollbackNotes = 'T039 synthetic rollback ' . $token;
        $this->trackTransactionNotes($ownerA, $rollbackNotes);
        $config = require dirname(__DIR__, 2) . '/src/config/database.php';
        $failingDatabase = new Database(new FailingBillUpdatePdo($config));
        $failingService = new BillService(new BillRepository($failingDatabase));

        try {
            $failingService->settle($ownerA, $rollbackBill->id, [
                'actual_amount' => '9000',
                'paid_date' => '2098-02-04',
                'payment_account_id' => $accountA,
                'payment_method' => 'Synthetic cash',
                'notes' => $rollbackNotes,
            ]);
            self::fail('The injected settlement update failure did not propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic bill update failure.', $exception->getMessage());
        }

        $freshDatabase = Database::connect($config);
        self::assertSame(
            0,
            (int) $freshDatabase->fetchOne(
                'SELECT COUNT(*) AS row_count FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                ['owner_id' => $ownerA, 'notes' => $rollbackNotes]
            )['row_count']
        );
        self::assertSame(
            'unpaid',
            $freshDatabase->fetchOne(
                'SELECT status FROM bills WHERE owner_id = :owner_id AND id = :id',
                ['owner_id' => $ownerA, 'id' => $rollbackBill->id]
            )['status']
        );

        $settlementNotes = 'T039 synthetic committed settlement ' . $token;
        $this->trackTransactionNotes($ownerA, $settlementNotes);
        $settled = $service->settle($ownerA, $overdueBill->id, [
            'actual_amount' => '12500',
            'paid_date' => '2098-02-03',
            'payment_account_id' => $accountA,
            'payment_method' => 'Synthetic bank transfer',
            'notes' => $settlementNotes,
        ]);
        self::assertSame('2000-01-31', $settled->dueDate);
        self::assertSame('2098-02-03', $settled->paidDate);
        self::assertSame('12500', $settled->actualAmount);
        self::assertSame($accountA, $settled->paymentAccountId);
        self::assertSame('Preserve this original bill note.', $settled->notes);
        self::assertSame($settlementNotes, $settled->settlementNotes);

        $freshSettled = (new BillService(new BillRepository($freshDatabase)))
            ->findByOwnerAndId($ownerA, $overdueBill->id);
        self::assertSame('2098-02-03', $freshSettled?->paidDate);
        self::assertSame('12500', $freshSettled?->actualAmount);
        self::assertSame(
            1,
            (int) $freshDatabase->fetchOne(
                'SELECT COUNT(*) AS row_count FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                ['owner_id' => $ownerA, 'notes' => $settlementNotes]
            )['row_count']
        );
        $cashMovement = $freshDatabase->fetchOne(
            'SELECT transaction_type, status, amount, date, account_id FROM transactions '
            . 'WHERE owner_id = :owner_id AND id = :transaction_id',
            ['owner_id' => $ownerA, 'transaction_id' => $freshSettled?->transactionId]
        );
        self::assertSame('expense', $cashMovement['transaction_type']);
        self::assertSame('posted', $cashMovement['status']);
        self::assertSame('12500', (string) $cashMovement['amount']);
        self::assertSame('2098-02-03', $cashMovement['date']);
        self::assertSame($accountA, (string) $cashMovement['account_id']);
        $paymentMonthBills = $service->findForMonth($ownerA, '2098-02');
        self::assertCount(2, $paymentMonthBills);
        self::assertSame(
            1,
            count(array_filter($paymentMonthBills, static fn ($bill): bool => $bill->id === $overdueBill->id))
        );

        try {
            $service->settle($ownerA, $overdueBill->id, [
                'actual_amount' => '12500',
                'paid_date' => '2098-02-03',
                'payment_account_id' => $accountA,
                'payment_method' => 'Synthetic bank transfer',
                'notes' => $settlementNotes,
            ]);
            self::fail('A duplicate bill settlement was accepted.');
        } catch (BillConflictException $exception) {
            self::assertSame('status', $exception->field);
        }

        self::assertSame(
            1,
            (int) $freshDatabase->fetchOne(
                'SELECT COUNT(*) AS row_count FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                ['owner_id' => $ownerA, 'notes' => $settlementNotes]
            )['row_count']
        );
        self::assertNull($service->findByOwnerAndId($ownerB, $overdueBill->id));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function assertSafeTargetAndSchema(array $config): void
    {
        if (
            !isset($config['dsn'], $config['username'], $config['password'])
            || !is_string($config['dsn'])
            || !preg_match(
                '/\Amysql:host=(?:127\.0\.0\.1|localhost);port=3306;dbname=fintrack_t009_test;/',
                $config['dsn']
            )
            || $config['username'] !== 'fintrack_test'
        ) {
            self::fail('The bill integration target is not the dedicated loopback test schema.');
        }

        $pdo = new PDO(
            $config['dsn'],
            $config['username'],
            $config['password'],
            $config['options'] ?? []
        );
        $identity = $pdo->query(
            'SELECT DATABASE() AS selected_database, CURRENT_USER() AS effective_user, '
            . 'CURRENT_ROLE() AS active_roles, VERSION() AS version'
        )->fetch(PDO::FETCH_ASSOC);

        if (
            !is_array($identity)
            || $identity['selected_database'] !== 'fintrack_t009_test'
            || $identity['effective_user'] !== 'fintrack_test@localhost'
            || $identity['active_roles'] !== 'NONE'
            || !str_starts_with((string) $identity['version'], '8.4.3')
        ) {
            self::fail('The bill integration connection identity is not the verified local test target.');
        }

        $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $targetGrant = false;

        foreach ($grants as $grant) {
            if (stripos($grant, 'WITH GRANT OPTION') !== false) {
                self::fail('The bill integration account has an unexpected grant option.');
            }

            if (preg_match('/\bON\s+(.+?)\s+TO\b/i', $grant, $scopeMatches) !== 1) {
                self::fail('The bill integration account has an unexpected grant format.');
            }

            $scope = trim($scopeMatches[1]);

            if ($scope === '*.*') {
                if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) !== 1) {
                    self::fail('The bill integration account has unexpected global privileges.');
                }

                continue;
            }

            if (
                preg_match('/\A`?([^`.]+)`?\.(?:`?[^`.]+`?|\*)\z/D', $scope, $matches) !== 1
                || str_replace(['\\_', '\\%'], ['_', '%'], $matches[1]) !== 'fintrack_t009_test'
            ) {
                self::fail('The bill integration account has privileges outside the target schema.');
            }

            $targetGrant = true;
        }

        if (!$targetGrant) {
            self::fail('The bill integration account has no privileges on the target schema.');
        }

        $tables = $pdo->query(
            'SELECT TABLE_NAME, ENGINE, TABLE_TYPE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        )->fetchAll(PDO::FETCH_ASSOC);
        $expectedTables = [
            'accounts',
            'balance_snapshots',
            'bill_series',
            'bills',
            'budget_line_items',
            'income_records',
            'income_sources',
            'monthly_budgets',
            'salary_components',
            'transactions',
            'users',
        ];

        if (
            array_column($tables, 'TABLE_NAME') !== $expectedTables
            || count(array_filter(
                $tables,
                static fn (array $table): bool => $table['ENGINE'] === 'InnoDB'
                    && $table['TABLE_TYPE'] === 'BASE TABLE'
            )) !== count($expectedTables)
            || (int) $pdo->query(
                'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS '
                . 'WHERE CONSTRAINT_SCHEMA = DATABASE()'
            )->fetchColumn() !== 21
        ) {
            self::fail('The bill integration schema does not match the expected initial and bill migrations.');
        }

        $this->assertIndexes(
            $pdo,
            'bill_series',
            [
                'PRIMARY' => ['id'],
                'uq_bill_series_owner_id' => ['owner_id', 'id'],
                'ix_bill_series_owner_status_next_due' => ['owner_id', 'status', 'next_due_date'],
            ]
        );
        $this->assertIndexes(
            $pdo,
            'bills',
            [
                'PRIMARY' => ['id'],
                'uq_bills_owner_id' => ['owner_id', 'id'],
                'uq_bills_owner_transaction' => ['owner_id', 'transaction_id'],
                'uq_bills_series_due' => ['owner_id', 'series_id', 'due_date'],
                'ix_bills_owner_due_status' => ['owner_id', 'due_date', 'status'],
                'ix_bills_owner_paid_date' => ['owner_id', 'paid_date'],
                'ix_bills_owner_payment_account' => ['owner_id', 'payment_account_id'],
            ]
        );
        $checkConstraints = $pdo->query(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS '
            . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN (\'bill_series\', \'bills\') '
            . 'AND CONSTRAINT_TYPE = \'CHECK\' ORDER BY CONSTRAINT_NAME'
        )->fetchAll(PDO::FETCH_COLUMN);

        if ($checkConstraints !== ['ck_bill_series_anchor_day', 'ck_bills_recurrence_series', 'ck_bills_settlement_fields']) {
            self::fail('The bill integration schema is missing a migration check constraint.');
        }
    }

    /**
     * @param array<string, list<string>> $expectedIndexes
     */
    private function assertIndexes(PDO $pdo, string $table, array $expectedIndexes): void
    {
        $rows = $pdo->prepare(
            'SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name '
            . 'ORDER BY INDEX_NAME, SEQ_IN_INDEX'
        );
        $rows->execute(['table_name' => $table]);
        $indexes = [];

        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $indexes[$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
        }

        ksort($indexes);
        ksort($expectedIndexes);

        if ($indexes !== $expectedIndexes) {
            self::fail(sprintf('The indexes on %s do not match migration 003_bills.sql.', $table));
        }
    }

    private function createOwner(string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $email = sprintf('bill-workflow-%s-%s@invalid.example', $token, $label);
        $this->createdOwners[] = ['', $email];
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created_at)',
            ['email' => $email, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')]
        );
        $row = $database->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => $email]);

        if ($row === null) {
            self::fail('A synthetic test owner could not be identified.');
        }

        $ownerId = (string) $row['id'];
        $this->createdOwners[array_key_last($this->createdOwners)] = [$ownerId, $email];

        return $ownerId;
    }

    private function createAccount(string $ownerId, string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $name = sprintf('Synthetic bill account %s %s', $label, $token);
        $database->execute(
            'INSERT INTO accounts '
            . '(owner_id, name, account_type, opening_balance, opening_date, status) '
            . 'VALUES (:owner_id, :name, :account_type, :opening_balance, :opening_date, :status)',
            [
                'owner_id' => $ownerId,
                'name' => $name,
                'account_type' => 'bank',
                'opening_balance' => '0',
                'opening_date' => '2000-01-01',
                'status' => 'active',
            ]
        );
        $row = $database->fetchOne(
            'SELECT id FROM accounts WHERE owner_id = :owner_id AND name = :name',
            ['owner_id' => $ownerId, 'name' => $name]
        );

        if ($row === null) {
            self::fail('A synthetic payment account could not be identified.');
        }

        $accountId = (string) $row['id'];
        $this->createdAccounts[] = [$ownerId, $accountId];

        return $accountId;
    }

    private function trackSeries(string $ownerId, string $seriesId): void
    {
        $this->createdSeries[] = [$ownerId, $seriesId];
    }

    private function trackBill(string $ownerId, string $billId): void
    {
        $this->createdBills[] = [$ownerId, $billId];
    }

    private function trackTransactionNotes(string $ownerId, string $notes): void
    {
        $this->createdTransactionNotes[] = [$ownerId, $notes];
    }

    private function router(BillService $service): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new BillController($service))->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function routeContext(string $ownerId, string $csrfToken, array $body, array $query = []): array
    {
        return [
            'session' => ['user_id' => $ownerId, 'csrf_token' => $csrfToken],
            'csrf_token' => $csrfToken,
            'csrf_request_token' => $csrfToken,
            'query' => $query,
            'body' => $body,
        ];
    }
}

final class FailingBillUpdatePdo extends PDO
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        parent::__construct($config['dsn'], $config['username'], $config['password'], $config['options'] ?? []);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with(ltrim($query), 'UPDATE bills SET status')) {
            throw new RuntimeException('Synthetic bill update failure.');
        }

        return parent::prepare($query, $options);
    }
}
