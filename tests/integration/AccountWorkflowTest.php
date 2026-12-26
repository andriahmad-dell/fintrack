<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\AccountConflictException;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\AccountValidationException;
use FinTrack\Persistence\AccountRepository;
use FinTrack\Persistence\Database;
use FinTrack\Support\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class AccountWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdSnapshots = [];
    private array $createdTransactions = [];
    private array $createdAccounts = [];
    private array $createdOwners = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in local MySQL account workflow check is disabled.');
        }

        $config = require dirname(__DIR__, 2) . '/src/config/database.php';
        $this->assertSafeTargetAndSchema($config);
        $this->database = Database::connect($config);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            foreach ($this->createdOwners as [$ownerId]) {
                if ($ownerId !== '') {
                    $this->database->execute(
                        'DELETE FROM record_change_audit WHERE owner_id = :owner_id AND record_type = :record_type',
                        ['owner_id' => $ownerId, 'record_type' => 'account']
                    );
                }
            }
            foreach ($this->createdSnapshots as [$ownerId, $id]) {
                $this->database->execute(
                    'DELETE FROM balance_snapshots WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $id]
                );
            }

            foreach ($this->createdTransactions as [$ownerId, $id]) {
                $this->database->execute(
                    'DELETE FROM transactions WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $id]
                );
            }

            foreach ($this->createdAccounts as [$ownerId, $id]) {
                $this->database->execute(
                    'DELETE FROM accounts WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $id]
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

    public function testReconciliationBoundariesDoubleCountPreventionAndOwnerIsolation(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner('a', $token);
        $ownerB = $this->createOwner('b', $token);
        $service = new AccountService(new AccountRepository($database));

        // Create Owner A accounts (bank, wallet, card) and Owner B bank account
        $bankA = $service->createAccount($ownerA, [
            'name' => 'Synthetic Bank A',
            'provider' => 'BankCo',
            'account_type' => 'bank',
            'identifier_masked' => '****1234',
            'opening_balance' => '1000000',
            'opening_date' => '2098-01-01',
        ]);
        $this->createdAccounts[] = [$ownerA, $bankA->id];

        $walletA = $service->createAccount($ownerA, [
            'name' => 'Synthetic Wallet A',
            'account_type' => 'digital_wallet',
            'identifier_masked' => '•• 5678',
            'opening_balance' => '200000',
            'opening_date' => '2098-01-01',
        ]);
        $this->createdAccounts[] = [$ownerA, $walletA->id];

        $cardA = $service->createAccount($ownerA, [
            'name' => 'Synthetic Card A',
            'account_type' => 'card',
            'identifier_masked' => 'ending 9012',
            'opening_balance' => '-150000',
            'opening_date' => '2098-01-01',
        ]);
        $this->createdAccounts[] = [$ownerA, $cardA->id];

        $bankB = $service->createAccount($ownerB, [
            'name' => 'Synthetic Bank B',
            'account_type' => 'bank',
            'identifier_masked' => '****4321',
            'opening_balance' => '500000',
            'opening_date' => '2098-01-01',
        ]);
        $this->createdAccounts[] = [$ownerB, $bankB->id];

        // Rejected credentials / full identifier must not echo or persist
        $fullNumber = '4111222233334444';
        try {
            $service->createAccount($ownerA, [
                'name' => 'Bad Account',
                'account_type' => 'bank',
                'identifier_masked' => $fullNumber,
                'opening_balance' => '0',
                'opening_date' => '2098-01-01',
            ]);
            self::fail('A full account number was accepted.');
        } catch (AccountValidationException $exception) {
            self::assertStringNotContainsString($fullNumber, $exception->getMessage());
        }
        self::assertCount(3, $service->findAllAccounts($ownerA));

        // Record transactions for Owner A testing date boundaries, voids, transfers, and card payments
        $txCutoff = $service->createTransaction($ownerA, [
            'transaction_type' => 'expense',
            'status' => 'posted',
            'amount' => '99999',
            'date' => '2098-01-01', // ON anchor date -> MUST be excluded from post-cutoff balance
            'category' => 'Cutoff day',
            'account_id' => $bankA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txCutoff->id];

        $txIncome = $service->createTransaction($ownerA, [
            'transaction_type' => 'income',
            'status' => 'posted',
            'amount' => '500000',
            'date' => '2098-01-05',
            'category' => 'Salary',
            'account_id' => $bankA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txIncome->id];

        $txCardPurchase = $service->createTransaction($ownerA, [
            'transaction_type' => 'expense',
            'status' => 'posted',
            'amount' => '150000',
            'date' => '2098-01-06',
            'category' => 'Groceries',
            'account_id' => $cardA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txCardPurchase->id];

        $txTransfer = $service->createTransaction($ownerA, [
            'transaction_type' => 'transfer',
            'status' => 'posted',
            'amount' => '100000',
            'date' => '2098-01-10',
            'category' => 'Top-up',
            'account_id' => $bankA->id,
            'counter_account_id' => $walletA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txTransfer->id];

        $txCardPayment = $service->createTransaction($ownerA, [
            'transaction_type' => 'card_payment',
            'status' => 'posted',
            'amount' => '200000',
            'date' => '2098-01-15', // ON snapshot date -> MUST be included!
            'category' => 'Card payoff',
            'account_id' => $bankA->id,
            'counter_account_id' => $cardA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txCardPayment->id];

        $txVoid = $service->createTransaction($ownerA, [
            'transaction_type' => 'expense',
            'status' => 'void',
            'amount' => '333333',
            'date' => '2098-01-15',
            'category' => 'Cancelled',
            'account_id' => $bankA->id,
        ]);
        $this->createdTransactions[] = [$ownerA, $txVoid->id];

        $overviewA = $service->buildOverview($ownerA);
        // Cash flow counts ONLY posted income (500k) and posted expenses (99,999 + 150,000 = 249,999).
        // Transfer (100k), card payment (200k), and void (333,333) are NOT counted as expense/income!
        self::assertSame([
            'income_total' => '500000',
            'expense_total' => '249999',
            'transfer_total' => '100000',
            'card_payment_total' => '200000',
            'net_cash_flow' => '250001',
        ], $overviewA['cash_flow']);

        $liveBalances = [];
        foreach ($overviewA['accounts'] as $entry) {
            $liveBalances[$entry['account']->id] = $entry['live_balance'];
        }
        // Bank A: 1,000,000 + 500,000 - 100,000 - 200,000 = 1,200,000 (cutoff tx & void excluded)
        self::assertSame('1200000', $liveBalances[$bankA->id]);
        // Wallet A: 200,000 + 100,000 = 300,000
        self::assertSame('300000', $liveBalances[$walletA->id]);
        // Card A: -150,000 - 150,000 + 200,000 = -100,000
        self::assertSame('-100000', $liveBalances[$cardA->id]);

        // Snapshot ON opening_date with no prior confirmed snapshot -> underdetermined
        $snapOpening = $service->createSnapshot($ownerA, $bankA->id, [
            'snapshot_date' => '2098-01-01',
            'reported_balance' => '1000000',
        ]);
        $this->createdSnapshots[] = [$ownerA, $snapOpening->id];
        self::assertNull($snapOpening->calculatedBalance);
        self::assertNull($snapOpening->difference);
        self::assertSame('underdetermined', $snapOpening->reviewStatus);

        // Matched snapshot on 2098-01-15: calculated = 1,200,000, reported = 1,200,000
        $snapJan15 = $service->createSnapshot($ownerA, $bankA->id, [
            'snapshot_date' => '2098-01-15',
            'reported_balance' => '1200000',
        ]);
        $this->createdSnapshots[] = [$ownerA, $snapJan15->id];
        self::assertSame('1200000', $snapJan15->calculatedBalance);
        self::assertSame('0', $snapJan15->difference);
        self::assertSame('matched', $snapJan15->reviewStatus);
        self::assertFalse($snapJan15->isConfirmedAnchor());

        // Duplicate snapshot on same account/date -> 409 conflict
        try {
            $service->createSnapshot($ownerA, $bankA->id, [
                'snapshot_date' => '2098-01-15',
                'reported_balance' => '1111111',
            ]);
            self::fail('A duplicate snapshot date was accepted.');
        } catch (AccountConflictException $exception) {
            self::assertSame('snapshot_date', $exception->field);
        }

        // Subsequent snapshot on 2098-01-31 with a mismatch -> must preserve difference & reported_balance
        // AND anchor from opening_date (2098-01-01), NOT from the merely matched 2098-01-15 snapshot!
        $snapJan31 = $service->createSnapshot($ownerA, $bankA->id, [
            'snapshot_date' => '2098-01-31',
            'reported_balance' => '1195000',
        ]);
        $this->createdSnapshots[] = [$ownerA, $snapJan31->id];
        self::assertSame('1200000', $snapJan31->calculatedBalance);
        self::assertSame('-5000', $snapJan31->difference);
        self::assertSame('needs_review', $snapJan31->reviewStatus);
        self::assertSame('1195000', $snapJan31->reportedBalance);

        // Two-user denial tests (no writes occur on denial!)
        $txCountABefore = (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM transactions WHERE owner_id = :o',
            ['o' => $ownerA]
        )['c'];
        $txCountBBefore = (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM transactions WHERE owner_id = :o',
            ['o' => $ownerB]
        )['c'];
        $snapCountABefore = (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM balance_snapshots WHERE owner_id = :o',
            ['o' => $ownerA]
        )['c'];

        // 1. Owner B cannot update Owner A's account
        try {
            $service->updateAccount($ownerB, $bankA->id, ['name' => 'Hijacked', 'status' => 'archived']);
            self::fail("Owner B updated Owner A's account.");
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $bankAAfter = (new AccountRepository($database))->findAccountByOwnerAndId($ownerA, $bankA->id);
        self::assertSame('Synthetic Bank A', $bankAAfter?->name);
        self::assertSame('active', $bankAAfter?->status);

        // 2. Owner B cannot create a snapshot on Owner A's account
        try {
            $service->createSnapshot($ownerB, $bankA->id, [
                'snapshot_date' => '2098-02-01',
                'reported_balance' => '1',
            ]);
            self::fail("Owner B created a snapshot on Owner A's account.");
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame($snapCountABefore, (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM balance_snapshots WHERE owner_id = :o',
            ['o' => $ownerA]
        )['c']);

        // 3. Owner B cannot see Owner A's accounts, snapshots, or transactions
        $overviewB = $service->buildOverview($ownerB);
        self::assertCount(1, $overviewB['accounts']);
        self::assertSame($bankB->id, $overviewB['accounts'][0]['account']->id);
        self::assertSame([], $overviewB['transactions']);
        self::assertSame([], $service->findSnapshots($ownerB));

        // 4. Owner B cannot reference Owner A's account as account_id
        try {
            $service->createTransaction($ownerB, [
                'transaction_type' => 'expense',
                'amount' => '100',
                'date' => '2098-01-20',
                'category' => 'Steal',
                'account_id' => $bankA->id,
            ]);
            self::fail("Owner B referenced Owner A's account as account_id.");
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }

        // 5. Owner B cannot reference Owner A's account as counter_account_id
        try {
            $service->createTransaction($ownerB, [
                'transaction_type' => 'transfer',
                'amount' => '100',
                'date' => '2098-01-20',
                'category' => 'Leak',
                'account_id' => $bankB->id,
                'counter_account_id' => $bankA->id,
            ]);
            self::fail("Owner B referenced Owner A's account as counter_account_id.");
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }

        self::assertSame($txCountABefore, (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM transactions WHERE owner_id = :o',
            ['o' => $ownerA]
        )['c']);
        self::assertSame($txCountBBefore, (int) $database->fetchOne(
            'SELECT COUNT(*) AS c FROM transactions WHERE owner_id = :o',
            ['o' => $ownerB]
        )['c']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function assertSafeTargetAndSchema(array $config): void
    {
        if (
            !isset($config['dsn'], $config['username'], $config['password'])
            || !is_string($config['dsn'])
            || (
                !str_contains($config['dsn'], 'host=127.0.0.1;port=3306;dbname=fintrack_t009_test;')
                && !str_contains($config['dsn'], 'host=localhost;port=3306;dbname=fintrack_t009_test;')
            )
            || $config['username'] !== 'fintrack_test'
        ) {
            self::fail('The account integration target is not the dedicated loopback test schema.');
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
            self::fail('The account integration connection identity is not the verified local test target.');
        }

        $targetGrant = false;

        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (
                stripos($grant, 'WITH GRANT OPTION') !== false
                || preg_match('/\bON\s+(.+?)\s+TO\b/i', $grant, $scopeMatches) !== 1
            ) {
                self::fail('The account integration account has an unexpected grant.');
            }

            $scope = trim($scopeMatches[1]);

            if ($scope === '*.*') {
                if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) !== 1) {
                    self::fail('The account integration account has unexpected global privileges.');
                }

                continue;
            }

            if (
                preg_match('/\A`?([^`.]+)`?\.(?:`?[^`.]+`?|\*)\z/D', $scope, $matches) !== 1
                || str_replace(['\\_', '\\%'], ['_', '%'], $matches[1]) !== 'fintrack_t009_test'
            ) {
                self::fail('The account integration account has privileges outside the target schema.');
            }

            $targetGrant = true;
        }

        if (!$targetGrant) {
            self::fail('The account integration account has no privileges on the target schema.');
        }

        $expectedTables = [
            'accounts',
            'balance_snapshots',
            'bill_series',
            'bills',
            'budget_line_items',
            'income_records',
            'income_sources',
            'monthly_budgets',
            'record_change_audit',
            'salary_components',
            'transactions',
            'users',
        ];
        $tables = $pdo->query(
            'SELECT TABLE_NAME, ENGINE, TABLE_TYPE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        )->fetchAll(PDO::FETCH_ASSOC);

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
            )->fetchColumn() !== 22
            || (int) $pdo->query(
                'SELECT COUNT(DISTINCT CONCAT(TABLE_NAME, \':\', INDEX_NAME)) '
                . 'FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchColumn() !== 49
        ) {
            self::fail('The account integration schema does not match the verified migrations.');
        }

        foreach ($expectedTables as $table) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();

            if ($count !== 0) {
                self::fail('The account integration schema contains unexpected fixture rows.');
            }
        }
    }

    private function createOwner(string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $email = sprintf('account-workflow-%s-%s@invalid.example', $token, $label);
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
}
