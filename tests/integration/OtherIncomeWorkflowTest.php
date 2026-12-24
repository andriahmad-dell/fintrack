<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\IncomeSourceConflictException;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\IncomeSourceRepository;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Support\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class OtherIncomeWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdIncomes = [];
    private array $createdSources = [];
    private array $createdOwners = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in local MySQL other-income workflow check is disabled.');
        }

        $config = require dirname(__DIR__, 2) . '/src/config/database.php';
        $this->assertSafeTargetAndSchema($config);
        $this->database = Database::connect($config);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            foreach ($this->createdIncomes as [$ownerId, $incomeId]) {
                $this->database->execute(
                    'DELETE FROM income_records WHERE owner_id = :owner_id AND id = :income_id '
                    . 'AND income_type = :income_type',
                    ['owner_id' => $ownerId, 'income_id' => $incomeId, 'income_type' => 'other']
                );
            }

            foreach ($this->createdSources as [$ownerId, $sourceId]) {
                $this->database->execute(
                    'DELETE FROM income_sources WHERE owner_id = :owner_id AND id = :source_id',
                    ['owner_id' => $ownerId, 'source_id' => $sourceId]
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

    public function testOtherIncomeUsesSeparatePeriodBasesAndOwnerScopedSources(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner('a', $token);
        $ownerB = $this->createOwner('b', $token);
        $sourceRepository = new IncomeSourceRepository($database);
        $incomeRepository = new OtherIncomeRepository($database);
        $sourceService = new IncomeSourceService($sourceRepository);
        $incomeService = new OtherIncomeService($incomeRepository);
        $sourceA = $sourceService->create($ownerA, ['name' => 'Synthetic consulting']);
        $sourceB = $sourceService->create($ownerB, ['name' => 'Synthetic consulting']);
        $this->createdSources[] = [$sourceA->ownerId, $sourceA->id];
        $this->createdSources[] = [$sourceB->ownerId, $sourceB->id];

        try {
            $sourceService->create($ownerA, ['name' => 'Synthetic consulting']);
            self::fail('A duplicate owner-specific income source was accepted.');
        } catch (IncomeSourceConflictException $exception) {
            self::assertSame('name', $exception->field);
        }

        $incomeA1 = $incomeService->create($ownerA, [
            'source_id' => $sourceA->id,
            'amount' => '15000',
            'earning_period' => '2098-01',
            'received_date' => '2098-02-03',
            'notes' => 'Received after the earning period.',
            'fiscal_year' => '2098',
            'fiscal_quarter' => '1',
        ]);
        $this->trackIncome($incomeA1);
        $incomeA2 = $incomeService->create($ownerA, [
            'source_id' => $sourceA->id,
            'amount' => '2000',
            'earning_period' => '2098-02',
            'received_date' => '2098-01-31',
        ]);
        $this->trackIncome($incomeA2);
        $incomeB = $incomeService->create($ownerB, [
            'source_id' => $sourceB->id,
            'amount' => '5000',
            'earning_period' => '2098-01',
            'received_date' => '2098-01-15',
        ]);
        $this->trackIncome($incomeB);

        self::assertSame('2098-01', $incomeA1->earningPeriod);
        self::assertSame('2098-02-03', $incomeA1->receivedDate);
        self::assertSame(2098, $incomeA1->fiscalYear);
        self::assertSame(1, $incomeA1->fiscalQuarter);
        self::assertSame('Synthetic consulting', $incomeA1->sourceName);
        self::assertSame(
            [$incomeA1->id],
            array_map(
                static fn ($income): string => $income->id,
                $incomeService->findForPeriod($ownerA, '2098-01', 'earning_period')
            )
        );
        self::assertSame(
            [$incomeA1->id],
            array_map(
                static fn ($income): string => $income->id,
                $incomeService->findForPeriod($ownerA, '2098-02', 'received_date')
            )
        );
        self::assertSame(
            [$incomeA2->id],
            array_map(
                static fn ($income): string => $income->id,
                $incomeService->findForPeriod($ownerA, '2098-02', 'earning_period')
            )
        );
        self::assertSame(
            [$incomeA2->id],
            array_map(
                static fn ($income): string => $income->id,
                $incomeService->findForPeriod($ownerA, '2098-01', 'received_date')
            )
        );
        self::assertSame(
            [$incomeB->id],
            array_map(
                static fn ($income): string => $income->id,
                $incomeService->findForPeriod($ownerB, '2098-01', 'earning_period')
            )
        );
        try {
            $incomeService->create($ownerA, [
                'source_id' => $sourceB->id,
                'amount' => '1',
                'earning_period' => '2098-01',
                'received_date' => '2098-01-01',
            ]);
            self::fail("Another owner's income source was accepted.");
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }

        try {
            $sourceService->setStatus($ownerB, $sourceA->id, 'inactive');
            self::fail("Another owner's income source was changed.");
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }

        $inactive = $sourceService->setStatus($ownerA, $sourceA->id, 'inactive');
        self::assertSame('inactive', $inactive->status);
        self::assertCount(1, $incomeService->findForPeriod($ownerA, '2098-01', 'earning_period'));
        self::assertSame(
            'active',
            $sourceService->findAll($ownerB)[0]->status
        );
        self::assertSame(
            2,
            (int) $database->fetchOne(
                'SELECT COUNT(*) AS row_count FROM income_records WHERE owner_id = :owner_id '
                . 'AND income_type = :income_type',
                ['owner_id' => $ownerA, 'income_type' => 'other']
            )['row_count']
        );

        try {
            $incomeService->create($ownerA, [
                'source_id' => $sourceA->id,
                'amount' => '1',
                'earning_period' => '2098-01',
                'received_date' => '2098-01-01',
            ]);
            self::fail('An inactive source was accepted for new income.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }

        self::assertSame(
            2,
            (int) $database->fetchOne(
                'SELECT COUNT(*) AS row_count FROM income_records WHERE owner_id = :owner_id '
                . 'AND income_type = :income_type',
                ['owner_id' => $ownerA, 'income_type' => 'other']
            )['row_count']
        );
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
            self::fail('The other-income integration target is not the dedicated loopback test schema.');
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
            self::fail('The other-income integration connection identity is not the verified local test target.');
        }

        $targetGrant = false;

        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (
                stripos($grant, 'WITH GRANT OPTION') !== false
                || preg_match('/\bON\s+(.+?)\s+TO\b/i', $grant, $scopeMatches) !== 1
            ) {
                self::fail('The other-income integration account has an unexpected grant.');
            }

            $scope = trim($scopeMatches[1]);

            if ($scope === '*.*') {
                if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) !== 1) {
                    self::fail('The other-income integration account has unexpected global privileges.');
                }

                continue;
            }

            if (
                preg_match('/\A`?([^`.]+)`?\.(?:`?[^`.]+`?|\*)\z/D', $scope, $matches) !== 1
                || str_replace(['\\_', '\\%'], ['_', '%'], $matches[1]) !== 'fintrack_t009_test'
            ) {
                self::fail('The other-income integration account has privileges outside the target schema.');
            }

            $targetGrant = true;
        }

        if (!$targetGrant) {
            self::fail('The other-income integration account has no privileges on the target schema.');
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
            || (int) $pdo->query(
                'SELECT COUNT(DISTINCT CONCAT(TABLE_NAME, \':\', INDEX_NAME)) '
                . 'FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchColumn() !== 47
        ) {
            self::fail('The other-income integration schema does not match the verified migrations.');
        }

        foreach ($expectedTables as $table) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();

            if ($count !== 0) {
                self::fail('The other-income integration schema contains unexpected fixture rows.');
            }
        }
    }

    private function createOwner(string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $email = sprintf('other-income-workflow-%s-%s@invalid.example', $token, $label);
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

    private function trackIncome(\FinTrack\Domain\Finance\IncomeRecord $income): void
    {
        $this->createdIncomes[] = [$income->ownerId, $income->id];
    }
}
