<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Http\Controllers\SalaryController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class SalaryWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdIncomes = [];
    private array $createdOwners = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in local MySQL salary workflow check is disabled.');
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
                    'DELETE FROM salary_components WHERE owner_id = :owner_id AND income_record_id = :income_id',
                    ['owner_id' => $ownerId, 'income_id' => $incomeId]
                );
                $this->database->execute(
                    'DELETE FROM income_records WHERE owner_id = :owner_id AND id = :income_id',
                    ['owner_id' => $ownerId, 'income_id' => $incomeId]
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

    public function testSalaryEntryReviewAndComponentWritesAreOwnerScoped(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner('a', $token);
        $ownerB = $this->createOwner('b', $token);
        $service = new SalaryService(new SalaryRepository($database));
        $salaryA = $service->create($ownerA, [
            'amount' => '80000',
            'earning_period' => '2098-05',
            'received_date' => '2098-05-25',
            'source_name' => 'Synthetic employer A',
            'notes' => 'Synthetic payroll A',
            'fiscal_year' => 2098,
            'fiscal_quarter' => 2,
            'components' => [
                ['component_type' => 'base_salary', 'amount' => '100000'],
                ['component_type' => 'income_tax', 'amount' => '-20000'],
                ['component_type' => 'take_home_pay', 'amount' => '80000'],
            ],
        ]);
        $this->trackIncome($salaryA);

        self::assertSame([
            'component_total' => '80000',
            'take_home_amount' => '80000',
            'difference' => '0',
            'matches' => true,
        ], $salaryA->componentReconciliation());
        self::assertSame(2098, $salaryA->fiscalYear);
        self::assertSame(2, $salaryA->fiscalQuarter);

        $salaryB = $service->create($ownerB, [
            'amount' => '90000',
            'earning_period' => '2098-05',
            'source_name' => 'Synthetic employer B',
        ]);
        $this->trackIncome($salaryB);

        $added = $service->addComponent($ownerA, $salaryA->id, [
            'component_type' => 'commission',
            'amount' => '5000',
        ]);
        self::assertCount(4, $added->components);
        self::assertNull($added->transactionId);
        self::assertNull($service->findByOwnerAndId($ownerA, $salaryB->id));

        $router = $this->router($service);
        $csrfToken = str_repeat('d', 64);
        $ownerAReview = $router->dispatch(
            'GET',
            '/salary?earning_period=2098-05',
            $this->context($ownerA, $csrfToken, [], ['earning_period' => '2098-05'])
        );
        self::assertSame(200, $ownerAReview->status());
        self::assertStringContainsString('Synthetic employer A', $ownerAReview->body());
        self::assertStringNotContainsString('Synthetic employer B', $ownerAReview->body());

        $deniedRead = $router->dispatch(
            'GET',
            '/salary?earning_period=2098-05',
            $this->context($ownerB, $csrfToken, [], ['earning_period' => '2098-05'])
        );
        self::assertSame(200, $deniedRead->status());
        self::assertStringContainsString('Synthetic employer B', $deniedRead->body());
        self::assertStringNotContainsString('Synthetic employer A', $deniedRead->body());

        $deniedWrite = $router->dispatch(
            'POST',
            '/income/' . $salaryB->id . '/components',
            $this->context($ownerA, $csrfToken, [
                'component_type' => 'bonus',
                'amount' => '1000',
            ])
        );
        self::assertSame(404, $deniedWrite->status());
        self::assertCount(0, $service->findByOwnerAndId($ownerB, $salaryB->id)?->components ?? []);

        self::assertSame(
            0,
            (int) $database->fetchOne(
                'SELECT COUNT(*) AS row_count FROM transactions WHERE owner_id IN (:owner_a, :owner_b)',
                ['owner_a' => $ownerA, 'owner_b' => $ownerB]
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
            self::fail('The salary integration target is not the dedicated loopback test schema.');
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
            self::fail('The salary integration connection identity is not the verified local test target.');
        }

        $targetGrant = false;

        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (
                stripos($grant, 'WITH GRANT OPTION') !== false
                || preg_match('/\bON\s+(.+?)\s+TO\b/i', $grant, $scopeMatches) !== 1
            ) {
                self::fail('The salary integration account has an unexpected grant.');
            }

            $scope = trim($scopeMatches[1]);

            if ($scope === '*.*') {
                if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) !== 1) {
                    self::fail('The salary integration account has unexpected global privileges.');
                }

                continue;
            }

            if (
                preg_match('/\A`?([^`.]+)`?\.(?:`?[^`.]+`?|\*)\z/D', $scope, $matches) !== 1
                || str_replace(['\\_', '\\%'], ['_', '%'], $matches[1]) !== 'fintrack_t009_test'
            ) {
                self::fail('The salary integration account has privileges outside the target schema.');
            }

            $targetGrant = true;
        }

        if (!$targetGrant) {
            self::fail('The salary integration account has no privileges on the target schema.');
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
            'payslip_reviews',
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
            )->fetchColumn() !== 23
            || (int) $pdo->query(
                'SELECT COUNT(DISTINCT CONCAT(TABLE_NAME, \':\', INDEX_NAME)) '
                . 'FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchColumn() !== 53
        ) {
            self::fail('The salary integration schema must include migrations 001, 003 and 004.');
        }

        foreach ($expectedTables as $table) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();

            if ($count !== 0) {
                self::fail('The salary integration schema contains unexpected fixture rows.');
            }
        }
    }

    private function createOwner(string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified local MySQL test connection is unavailable.');
        }

        $email = sprintf('salary-workflow-%s-%s@invalid.example', $token, $label);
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

    private function router(SalaryService $service): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new SalaryController($service))->registerRoutes($router);

        return $router;
    }

    private function context(string $ownerId, string $csrfToken, array $body, array $query = []): array
    {
        return [
            'session' => ['user_id' => $ownerId, 'csrf_token' => $csrfToken],
            'csrf_token' => $csrfToken,
            'csrf_request_token' => $csrfToken,
            'body' => $body,
            'query' => $query,
        ];
    }
}
