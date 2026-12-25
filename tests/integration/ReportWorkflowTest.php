<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ReportService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Support\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReportWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdOwners = [];
    private array $createdReportPeriods = [];
    private array $createdIncomeRecords = [];
    private array $createdBills = [];
    private array $createdSnapshots = [];
    private array $createdTransactionNotes = [];
    private array $createdLineItems = [];
    private array $createdBudgets = [];
    private array $createdAccounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_REPORT_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in Phase 9 MySQL workflow check is disabled.');
        }

        $config = $this->configurationFromEnvironment();
        $this->assertSafeTarget($config);
        $this->database = new Database(new PDO(
            $config['dsn'],
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        ));
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            foreach ($this->createdReportPeriods as [$ownerId, $selection]) {
                $this->database->execute(
                    'DELETE FROM report_periods WHERE owner_id = :owner_id AND period_type = :period_type '
                    . 'AND start_date = :start_date AND end_date = :end_date '
                    . 'AND income_basis = :income_basis AND bill_basis = :bill_basis',
                    array_merge(['owner_id' => $ownerId], $selection)
                );
            }

            foreach ($this->createdIncomeRecords as [$ownerId, $transactionId]) {
                $this->database->execute(
                    'DELETE FROM income_records WHERE owner_id = :owner_id AND transaction_id = :transaction_id',
                    ['owner_id' => $ownerId, 'transaction_id' => $transactionId]
                );
            }

            foreach ($this->createdBills as [$ownerId, $name]) {
                $this->database->execute(
                    'DELETE FROM bills WHERE owner_id = :owner_id AND name = :name',
                    ['owner_id' => $ownerId, 'name' => $name]
                );
            }

            foreach ($this->createdSnapshots as [$ownerId, $accountId, $snapshotDate]) {
                $this->database->execute(
                    'DELETE FROM balance_snapshots WHERE owner_id = :owner_id AND account_id = :account_id '
                    . 'AND snapshot_date = :snapshot_date',
                    ['owner_id' => $ownerId, 'account_id' => $accountId, 'snapshot_date' => $snapshotDate]
                );
            }

            foreach ($this->createdTransactionNotes as [$ownerId, $notes]) {
                $this->database->execute(
                    'DELETE FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                    ['owner_id' => $ownerId, 'notes' => $notes]
                );
            }

            foreach ($this->createdLineItems as [$ownerId, $budgetId, $name]) {
                $this->database->execute(
                    'DELETE FROM budget_line_items WHERE owner_id = :owner_id AND budget_id = :budget_id '
                    . 'AND name = :name',
                    ['owner_id' => $ownerId, 'budget_id' => $budgetId, 'name' => $name]
                );
            }

            foreach ($this->createdBudgets as [$ownerId, $yearMonth]) {
                $this->database->execute(
                    'DELETE FROM monthly_budgets WHERE owner_id = :owner_id AND `year_month` = :year_month',
                    ['owner_id' => $ownerId, 'year_month' => $yearMonth]
                );
            }

            foreach ($this->createdAccounts as [$ownerId, $name]) {
                $this->database->execute(
                    'DELETE FROM accounts WHERE owner_id = :owner_id AND name = :name',
                    ['owner_id' => $ownerId, 'name' => $name]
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

    public function testMonthlyCustomAndAnnualTotalsMatchOwnerScopedUnderlyingRecords(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified report test database is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner($database, $token, 'a');
        $ownerB = $this->createOwner($database, $token, 'b');
        $accountA = $this->createAccount($database, $ownerA, 'a-main', $token);
        $counterAccountA = $this->createAccount($database, $ownerA, 'a-counter', $token);
        $accountB = $this->createAccount($database, $ownerB, 'b-main', $token);
        $budgetId = $this->createBudget($database, $ownerA);
        $lineItemId = $this->createLineItem($database, $ownerA, $budgetId);

        $incomeTransactionId = $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            null,
            'income',
            'posted',
            '1000',
            '2026-05-28',
            'Salary',
            null,
            $token,
            'a-income'
        );
        $this->createIncomeRecord($database, $ownerA, $incomeTransactionId, '1000', '2026-05', '2026-05-28');
        $priorEarningTransactionId = $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            null,
            'income',
            'posted',
            '75',
            '2026-05-02',
            'Prior earning paid in May',
            null,
            $token,
            'a-prior-earning'
        );
        $this->createIncomeRecord(
            $database,
            $ownerA,
            $priorEarningTransactionId,
            '75',
            '2026-04',
            '2026-05-02'
        );
        $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            null,
            'expense',
            'posted',
            '300',
            '2026-05-20',
            'Groceries',
            $lineItemId,
            $token,
            'a-groceries'
        );
        $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            $counterAccountA,
            'transfer',
            'posted',
            '500',
            '2026-05-21',
            'Transfer',
            null,
            $token,
            'a-transfer'
        );
        $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            null,
            'card_payment',
            'posted',
            '400',
            '2026-05-22',
            'Card payment',
            null,
            $token,
            'a-card-payment'
        );
        $billTransactionId = $this->createTransaction(
            $database,
            $ownerA,
            $accountA,
            null,
            'expense',
            'posted',
            '150',
            '2026-06-03',
            'Utilities',
            null,
            $token,
            'a-bill-payment'
        );
        $this->createBill($database, $ownerA, $billTransactionId, $token, 'paid');
        $this->createBill($database, $ownerA, null, $token, 'unpaid');
        $this->createSnapshot($database, $ownerA, $accountA);

        $ownerBIncomeTransactionId = $this->createTransaction(
            $database,
            $ownerB,
            $accountB,
            null,
            'income',
            'posted',
            '200',
            '2026-05-28',
            'Other owner salary',
            null,
            $token,
            'b-income'
        );
        $this->createIncomeRecord($database, $ownerB, $ownerBIncomeTransactionId, '200', '2026-05', '2026-05-28');
        $this->createTransaction(
            $database,
            $ownerB,
            $accountB,
            null,
            'expense',
            'posted',
            '50',
            '2026-05-20',
            'Other owner costs',
            null,
            $token,
            'b-expense'
        );

        $service = new ReportService(new ReportRepository($database));
        $this->trackReportSelection($ownerA, '2026-05');
        $monthly = $service->buildReport($ownerA, ['period' => '2026-05']);
        $monthlyPeriod = $monthly['period'];
        self::assertSame('1000', $monthly['metrics']['income']['amount']);
        self::assertSame('300', $monthly['metrics']['actual_spending']['amount']);
        self::assertSame('775', $monthly['metrics']['net_cash_flow']['amount']);
        self::assertSame('500', $monthly['metrics']['budget']['planned_amount']);
        self::assertSame('300', $monthly['metrics']['budget']['actual_amount']);
        self::assertSame('200', $monthly['metrics']['budget']['variance']);
        self::assertNull($monthly['metrics']['bills']['amount']);
        self::assertSame(2, $monthly['metrics']['bills']['count']);
        self::assertSame('snapshot_date', $monthly['metrics']['snapshots']['basis']);
        $spendingRows = $service->findRecords($ownerA, $monthlyPeriod['id'], 'actual_spending')['records'];
        $this->assertRecordTotal('300', $spendingRows);
        $categoryRows = $service->findRecords($ownerA, $monthlyPeriod['id'], 'category_spending')['records'];
        $this->assertRecordTotal('300', $categoryRows);
        $budgetRows = $service->findRecords($ownerA, $monthlyPeriod['id'], 'budget_actual')['records'];
        $this->assertRecordTotal('300', $budgetRows);
        self::assertSame(1, $monthly['metrics']['snapshots']['count']);
        $incomeRows = $service->findRecords($ownerA, $monthlyPeriod['id'], 'income')['records'];
        $this->assertRecordTotal('1000', $incomeRows);

        $this->trackReportSelection($ownerA, '2026-05', 'received_date', 'due_date');
        $receivedDateReport = $service->buildReport($ownerA, [
            'period' => '2026-05',
            'income_basis' => 'received_date',
        ]);
        self::assertSame('1075', $receivedDateReport['metrics']['income']['amount']);
        $receivedDateRows = $service->findRecords($ownerA, $receivedDateReport['period']['id'], 'income')['records'];
        $this->assertRecordTotal('1075', $receivedDateRows);

        $this->trackReportSelection($ownerA, '2026-05', 'earning_period', 'payment_date');
        $paymentBasisReport = $service->buildReport($ownerA, [
            'period' => '2026-05',
            'bill_basis' => 'payment_date',
        ]);
        self::assertSame('0', $paymentBasisReport['metrics']['bills']['amount']);

        $this->trackReportSelection($ownerA, '2026-05-27..2026-06-03');
        $range = $service->buildReport($ownerA, ['period' => '2026-05-27..2026-06-03']);
        self::assertSame('1000', $range['metrics']['income']['amount']);
        self::assertSame('150', $range['metrics']['actual_spending']['amount']);
        $rangeRows = $service->findRecords($ownerA, $range['period']['id'], 'actual_spending')['records'];
        $this->assertRecordTotal('150', $rangeRows);

        $this->trackReportSelection($ownerA, '2026', 'earning_period', 'payment_date');
        $annual = $service->buildReport($ownerA, [
            'period' => '2026',
            'bill_basis' => 'payment_date',
        ]);
        self::assertSame('1075', $annual['metrics']['income']['amount']);
        self::assertSame('450', $annual['metrics']['actual_spending']['amount']);
        self::assertSame('625', $annual['metrics']['net_cash_flow']['amount']);
        self::assertSame('150', $annual['metrics']['bills']['amount']);
        $annualRows = $service->findRecords($ownerA, $annual['period']['id'], 'actual_spending')['records'];
        $this->assertRecordTotal('450', $annualRows);
        $paidBillRows = $service->findRecords($ownerA, $annual['period']['id'], 'bills')['records'];
        $this->assertRecordTotal('150', $paidBillRows);

        $this->trackReportSelection($ownerB, '2026-05');
        $otherOwnerReport = $service->buildReport($ownerB, ['period' => '2026-05']);
        self::assertSame('200', $otherOwnerReport['metrics']['income']['amount']);
        self::assertSame('50', $otherOwnerReport['metrics']['actual_spending']['amount']);
        try {
            $service->findRecords($ownerA, $otherOwnerReport['period']['id'], 'income');
            self::fail('A report drill-down for another owner was returned.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
    }

    /**
     * @return array{dsn: string, username: string, password: string}
     */
    private function configurationFromEnvironment(): array
    {
        $names = [
            'FINTRACK_REPORT_DB_HOST',
            'FINTRACK_REPORT_DB_PORT',
            'FINTRACK_REPORT_DB_DATABASE',
            'FINTRACK_REPORT_DB_USERNAME',
            'FINTRACK_REPORT_DB_PASSWORD',
            'FINTRACK_REPORT_DB_CHARSET',
        ];
        $values = [];
        $missing = [];

        foreach ($names as $name) {
            $value = getenv($name);

            if ($value === false || trim($value) === '') {
                $missing[] = $name;
            } else {
                $values[$name] = $value;
            }
        }

        if ($missing !== []) {
            self::fail('Missing report test settings: ' . implode(', ', $missing));
        }

        $port = filter_var(
            $values['FINTRACK_REPORT_DB_PORT'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]
        );

        if ($port === false) {
            self::fail('FINTRACK_REPORT_DB_PORT must be a valid port number.');
        }

        return [
            'dsn' => sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $values['FINTRACK_REPORT_DB_HOST'],
                $port,
                $values['FINTRACK_REPORT_DB_DATABASE'],
                $values['FINTRACK_REPORT_DB_CHARSET']
            ),
            'username' => $values['FINTRACK_REPORT_DB_USERNAME'],
            'password' => $values['FINTRACK_REPORT_DB_PASSWORD'],
        ];
    }

    /**
     * @param array{dsn: string, username: string, password: string} $config
     */
    private function assertSafeTarget(array $config): void
    {
        if (
            !preg_match('/\Amysql:host=(?:127\.0\.0\.1|localhost);port=3306;dbname=fintrack_t010_test;charset=utf8mb4\z/', $config['dsn'])
            || $config['username'] !== 'fintrack_t010_test'
        ) {
            self::fail('The report integration target is not the dedicated local t010 schema/account.');
        }

        $pdo = new PDO(
            $config['dsn'],
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $identity = $pdo->query(
            'SELECT DATABASE() AS selected_database, CURRENT_USER() AS effective_user, '
            . 'CURRENT_ROLE() AS active_roles, VERSION() AS version, @@port AS server_port'
        )->fetch(PDO::FETCH_ASSOC);

        if (
            !is_array($identity)
            || $identity['selected_database'] !== 'fintrack_t010_test'
            || $identity['effective_user'] !== 'fintrack_t010_test@localhost'
            || $identity['active_roles'] !== 'NONE'
            || (int) $identity['server_port'] !== 3306
            || !str_starts_with((string) $identity['version'], '8.4.')
        ) {
            self::fail('The report integration connection identity is not the verified local t010 target.');
        }

        $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $targetGrantCount = 0;

        foreach ($grants as $grant) {
            if (stripos($grant, 'WITH GRANT OPTION') !== false) {
                self::fail('The report integration account has an unexpected grant option.');
            }

            if (preg_match('/\AGRANT\s+(.+?)\s+ON\s+(.+?)\s+TO\b/i', $grant, $matches) !== 1) {
                self::fail('The report integration account has an unexpected privilege grant.');
            }

            $privileges = strtoupper(trim($matches[1]));
            $scope = trim($matches[2]);

            if ($scope === '*.*') {
                if ($privileges !== 'USAGE') {
                    self::fail('The report integration account has privileges outside its target schema.');
                }

                continue;
            }

            $normalizedScope = str_replace(['`', '\\_', '\\%'], ['', '_', '%'], $scope);

            if (
                $normalizedScope !== 'fintrack_t010_test.*'
                || $privileges === ''
            ) {
                self::fail('The report integration account has privileges outside the target schema or workflow.');
            }

            $targetGrantCount++;
        }

        if ($targetGrantCount !== 1) {
            self::fail('The report integration account does not have one schema-scoped workflow grant.');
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
            'report_periods',
            'salary_components',
            'transactions',
            'users',
        ];

        if (
            array_column($tables, 'TABLE_NAME') !== $expectedTables
            || count(array_filter(
                $tables,
                static fn (array $table): bool => $table['ENGINE'] === 'InnoDB' && $table['TABLE_TYPE'] === 'BASE TABLE'
            )) !== count($expectedTables)
            || (int) $pdo->query(
                'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS '
                . 'WHERE CONSTRAINT_SCHEMA = DATABASE()'
            )->fetchColumn() !== 22
            || (int) $pdo->query(
                "SELECT COUNT(DISTINCT CONCAT(TABLE_NAME, ':', INDEX_NAME)) "
                . 'FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchColumn() !== 51
        ) {
            self::fail('The report integration schema does not match the baseline plus migration 010.');
        }

        $columns = $pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'report_periods' "
            . 'ORDER BY ORDINAL_POSITION'
        )->fetchAll(PDO::FETCH_COLUMN);

        if ($columns !== [
            'id',
            'owner_id',
            'period_type',
            'start_date',
            'end_date',
            'date_basis',
            'income_basis',
            'bill_basis',
        ]) {
            self::fail('The report_periods columns do not match migration 010.');
        }

        $selectionIndex = $pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.STATISTICS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'report_periods' "
            . "AND INDEX_NAME = 'uq_report_periods_owner_selection' ORDER BY SEQ_IN_INDEX"
        )->fetchAll(PDO::FETCH_COLUMN);
        $dateIndex = $pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.STATISTICS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'report_periods' "
            . "AND INDEX_NAME = 'ix_report_periods_owner_dates' ORDER BY SEQ_IN_INDEX"
        )->fetchAll(PDO::FETCH_COLUMN);
        $ownerForeignKey = $pdo->query(
            "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME "
            . "FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = 'report_periods' AND CONSTRAINT_NAME = 'fk_report_periods_owner' "
            . 'ORDER BY ORDINAL_POSITION'
        )->fetch(PDO::FETCH_ASSOC);
        $dateCheck = $pdo->query(
            "SELECT CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS "
            . "WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'report_periods' "
            . "AND CONSTRAINT_NAME = 'ck_report_periods_date_order'"
        )->fetchColumn();

        if (
            $selectionIndex !== [
                'owner_id',
                'period_type',
                'start_date',
                'end_date',
                'income_basis',
                'bill_basis',
            ]
            || $dateIndex !== ['owner_id', 'start_date', 'end_date']
            || $ownerForeignKey !== [
                'COLUMN_NAME' => 'owner_id',
                'REFERENCED_TABLE_NAME' => 'users',
                'REFERENCED_COLUMN_NAME' => 'id',
            ]
            || $dateCheck !== 'CHECK'
        ) {
            self::fail('The report period indexes or owner/date constraints differ from migration 010.');
        }
    }

    private function createOwner(Database $database, string $token, string $label): string
    {
        $email = sprintf('report-workflow-%s-%s@invalid.example', $token, $label);
        $this->createdOwners[] = ['', $email];
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created_at)',
            ['email' => $email, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')]
        );
        $row = $database->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => $email]);

        if ($row === null) {
            throw new RuntimeException('A synthetic report owner could not be identified.');
        }

        $ownerId = (string) $row['id'];
        $this->createdOwners[array_key_last($this->createdOwners)] = [$ownerId, $email];

        return $ownerId;
    }

    private function createAccount(Database $database, string $ownerId, string $label, string $token): string
    {
        $name = 'Synthetic ' . $label . ' ' . $token;
        $this->createdAccounts[] = [$ownerId, $name];
        $database->execute(
            'INSERT INTO accounts '
            . '(owner_id, name, account_type, identifier_masked, opening_balance, opening_date) '
            . 'VALUES (:owner_id, :name, :account_type, :identifier_masked, :opening_balance, :opening_date)',
            [
                'owner_id' => $ownerId,
                'name' => $name,
                'account_type' => 'bank',
                'identifier_masked' => '****42',
                'opening_balance' => '0',
                'opening_date' => '2026-01-01',
            ]
        );
        $row = $database->fetchOne(
            'SELECT id FROM accounts WHERE owner_id = :owner_id AND name = :name',
            ['owner_id' => $ownerId, 'name' => 'Synthetic ' . $label . ' ' . $token]
        );

        if ($row === null) {
            throw new RuntimeException('A synthetic report account could not be identified.');
        }

        $accountId = (string) $row['id'];

        return $accountId;
    }

    private function createBudget(Database $database, string $ownerId): string
    {
        $yearMonth = '2026-05';
        $this->createdBudgets[] = [$ownerId, $yearMonth];
        $database->execute(
            'INSERT INTO monthly_budgets (owner_id, `year_month`, status) '
            . 'VALUES (:owner_id, :year_month, :status)',
            ['owner_id' => $ownerId, 'year_month' => $yearMonth, 'status' => 'active']
        );
        $row = $database->fetchOne(
            'SELECT id FROM monthly_budgets WHERE owner_id = :owner_id AND `year_month` = :year_month',
            ['owner_id' => $ownerId, 'year_month' => $yearMonth]
        );

        if ($row === null) {
            throw new RuntimeException('A synthetic report budget could not be identified.');
        }

        $budgetId = (string) $row['id'];

        return $budgetId;
    }

    private function createLineItem(Database $database, string $ownerId, string $budgetId): string
    {
        $name = 'Synthetic groceries';
        $this->createdLineItems[] = [$ownerId, $budgetId, $name];
        $database->execute(
            'INSERT INTO budget_line_items (owner_id, budget_id, name, category, planned_amount) '
            . 'VALUES (:owner_id, :budget_id, :name, :category, :planned_amount)',
            [
                'owner_id' => $ownerId,
                'budget_id' => $budgetId,
                'name' => $name,
                'category' => 'Groceries',
                'planned_amount' => '500',
            ]
        );
        $row = $database->fetchOne(
            'SELECT id FROM budget_line_items WHERE owner_id = :owner_id AND budget_id = :budget_id',
            ['owner_id' => $ownerId, 'budget_id' => $budgetId]
        );

        if ($row === null) {
            throw new RuntimeException('A synthetic report budget item could not be identified.');
        }

        $lineItemId = (string) $row['id'];

        return $lineItemId;
    }

    private function createTransaction(
        Database $database,
        string $ownerId,
        string $accountId,
        ?string $counterAccountId,
        string $type,
        string $status,
        string $amount,
        string $date,
        string $category,
        ?string $lineItemId,
        string $token,
        string $label
    ): string {
        $notes = sprintf('T075 synthetic report fixture %s %s %s', $token, $ownerId, $label);
        $this->createdTransactionNotes[] = [$ownerId, $notes];
        $database->execute(
            'INSERT INTO transactions '
            . '(owner_id, transaction_type, status, amount, date, category, account_id, '
            . 'counter_account_id, budget_line_item_id, notes) '
            . 'VALUES (:owner_id, :type, :status, :amount, :date, :category, :account_id, '
            . ':counter_account_id, :line_item_id, :notes)',
            [
                'owner_id' => $ownerId,
                'type' => $type,
                'status' => $status,
                'amount' => $amount,
                'date' => $date,
                'category' => $category,
                'account_id' => $accountId,
                'counter_account_id' => $counterAccountId,
                'line_item_id' => $lineItemId,
                'notes' => $notes,
            ]
        );
        $row = $database->fetchOne(
            'SELECT id FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
            ['owner_id' => $ownerId, 'notes' => $notes]
        );

        if ($row === null) {
            throw new RuntimeException('A synthetic report transaction could not be identified.');
        }

        $transactionId = (string) $row['id'];

        return $transactionId;
    }

    private function createIncomeRecord(
        Database $database,
        string $ownerId,
        string $transactionId,
        string $amount,
        string $earningPeriod,
        string $receivedDate
    ): void {
        $this->createdIncomeRecords[] = [$ownerId, $transactionId];
        $database->execute(
            'INSERT INTO income_records '
            . '(owner_id, income_type, amount, earning_period, received_date, source_name, transaction_id) '
            . 'VALUES (:owner_id, :income_type, :amount, :earning_period, :received_date, :source_name, :transaction_id)',
            [
                'owner_id' => $ownerId,
                'income_type' => 'salary',
                'amount' => $amount,
                'earning_period' => $earningPeriod,
                'received_date' => $receivedDate,
                'source_name' => 'Synthetic salary',
                'transaction_id' => $transactionId,
            ]
        );
    }

    private function createBill(
        Database $database,
        string $ownerId,
        ?string $transactionId,
        string $token,
        string $status
    ): void {
        $paid = $status === 'paid';
        $name = sprintf('Synthetic report bill %s %s', $token, $status);
        $this->createdBills[] = [$ownerId, $name];
        $database->execute(
            'INSERT INTO bills '
            . '(owner_id, name, category, recurrence, status, due_date, paid_date, actual_amount, transaction_id) '
            . 'VALUES (:owner_id, :name, :category, :recurrence, :status, :due_date, :paid_date, :actual_amount, :transaction_id)',
            [
                'owner_id' => $ownerId,
                'name' => $name,
                'category' => 'Utilities',
                'recurrence' => 'one_time',
                'status' => $status,
                'due_date' => $paid ? '2026-05-30' : '2026-05-25',
                'paid_date' => $paid ? '2026-06-03' : null,
                'actual_amount' => $paid ? '150' : null,
                'transaction_id' => $transactionId,
            ]
        );
    }

    private function createSnapshot(Database $database, string $ownerId, string $accountId): void
    {
        $this->createdSnapshots[] = [$ownerId, $accountId, '2026-05-31'];
        $database->execute(
            'INSERT INTO balance_snapshots '
            . '(owner_id, account_id, snapshot_date, reported_balance, review_status) '
            . 'VALUES (:owner_id, :account_id, :snapshot_date, :reported_balance, :review_status)',
            [
                'owner_id' => $ownerId,
                'account_id' => $accountId,
                'snapshot_date' => '2026-05-31',
                'reported_balance' => '1000',
                'review_status' => 'unreviewed',
            ]
        );
    }

    private function trackReportSelection(
        string $ownerId,
        string $period,
        string $incomeBasis = 'earning_period',
        string $billBasis = 'due_date'
    ): void {
        $selection = \FinTrack\Domain\Reports\ReportPeriod::parse($period, $incomeBasis, $billBasis);
        unset($selection['period'], $selection['date_basis']);
        $this->createdReportPeriods[] = [$ownerId, $selection];
    }

    /**
     * @param list<array<string, string|null>> $records
     */
    private function assertRecordTotal(string $expected, array $records): void
    {
        $total = \FinTrack\Domain\Finance\Money::fromIdr('0');

        foreach ($records as $record) {
            $total = $total->add(\FinTrack\Domain\Finance\Money::fromIdr($record['amount']));
        }

        self::assertSame($expected, (string) $total);
    }
}
