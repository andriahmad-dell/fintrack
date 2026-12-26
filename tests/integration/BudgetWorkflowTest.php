<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\BudgetConflictException;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Http\Controllers\BudgetController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Persistence\Database;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class BudgetWorkflowTest extends TestCase
{
    private ?Database $database = null;
    private array $createdOwners = [];
    private array $createdBudgets = [];
    private array $createdLineItems = [];
    private array $createdTransactionNotes = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('The opt-in local MySQL workflow check is disabled.');
        }

        $config = require dirname(__DIR__, 2) . '/src/config/database.php';
        $this->assertSafeTarget($config);
        $this->database = Database::connect($config);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            foreach ($this->createdOwners as [$ownerId]) {
                if ($ownerId !== '') {
                    $this->database->execute(
                        'DELETE FROM record_change_audit WHERE owner_id = :owner_id AND record_type = :record_type',
                        ['owner_id' => $ownerId, 'record_type' => 'budget']
                    );
                }
            }
            foreach ($this->createdTransactionNotes as [$ownerId, $notes]) {
                $this->database->execute(
                    'DELETE FROM transactions WHERE owner_id = :owner_id AND notes = :notes',
                    ['owner_id' => $ownerId, 'notes' => $notes]
                );
            }

            foreach ($this->createdLineItems as [$ownerId, $lineItemId]) {
                $this->database->execute(
                    'DELETE FROM budget_line_items WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $lineItemId]
                );
            }

            foreach ($this->createdBudgets as [$ownerId, $budgetId]) {
                $this->database->execute(
                    'DELETE FROM monthly_budgets WHERE owner_id = :owner_id AND id = :id',
                    ['owner_id' => $ownerId, 'id' => $budgetId]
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

    public function testBudgetsAreOwnerScopedAndRetainActualsAndPriorMonths(): void
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified test database is unavailable.');
        }

        $token = bin2hex(random_bytes(16));
        $ownerA = $this->createOwner('a', $token);
        $ownerB = $this->createOwner('b', $token);
        $repository = new BudgetRepository($database);
        $service = new BudgetService($repository);
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new BudgetController($service))->registerRoutes($router);
        $csrfToken = str_repeat('c', 64);
        $budgetA = $service->create($ownerA, [
            'year_month' => '2098-06',
            'line_items' => [
                ['name' => 'Synthetic groceries A', 'category' => 'Household', 'planned_amount' => '1000'],
            ],
        ]);
        $this->trackBudget($budgetA);
        $budgetB = $service->create($ownerB, [
            'year_month' => '2098-06',
            'line_items' => [
                ['name' => 'Synthetic groceries B', 'category' => 'Household', 'planned_amount' => '5000'],
            ],
        ]);
        $this->trackBudget($budgetB);
        $priorMonth = $service->create($ownerA, [
            'year_month' => '2098-05',
            'line_items' => [
                ['name' => 'Synthetic prior-month plan', 'category' => 'Household', 'planned_amount' => '250'],
            ],
        ]);
        $this->trackBudget($priorMonth);

        $lineItemA = $budgetA->lineItems()[0];
        $lineItemB = $budgetB->lineItems()[0];
        $this->trackLineItem($ownerA, $lineItemA['id']);
        $this->trackLineItem($ownerB, $lineItemB['id']);
        $seedKey = 't031-' . $token . '-budget-item';
        $seedHash = hash('sha256', 'synthetic budget seed fixture ' . $token);
        $database->execute(
            'UPDATE budget_line_items SET seed_source_key = :seed_key, seed_payload_hash = :seed_hash '
            . 'WHERE owner_id = :owner_id AND id = :line_item_id',
            [
                'seed_key' => $seedKey,
                'seed_hash' => $seedHash,
                'owner_id' => $ownerA,
                'line_item_id' => $lineItemA['id'],
            ]
        );
        $this->insertTransaction($ownerA, $lineItemA['id'], 'expense', 'posted', '300', '2098-06-02', $token, 'a-posted');
        $this->insertTransaction($ownerA, $lineItemA['id'], 'expense', 'void', '200', '2098-06-03', $token, 'a-void');
        $this->insertTransaction($ownerA, $lineItemA['id'], 'transfer', 'posted', '100', '2098-06-04', $token, 'a-transfer');
        $this->insertTransaction(
            $ownerA,
            $priorMonth->lineItems()[0]['id'],
            'expense',
            'posted',
            '900',
            '2098-05-31',
            $token,
            'a-prior'
        );
        $this->insertTransaction($ownerB, $lineItemB['id'], 'expense', 'posted', '4000', '2098-06-05', $token, 'b-posted');

        $ownerAReview = $router->dispatch(
            'GET',
            '/budgets?year_month=2098-06',
            $this->routeContext($ownerA, $csrfToken, [], '2098-06')
        );
        $ownerBReview = $router->dispatch(
            'GET',
            '/budgets?year_month=2098-06',
            $this->routeContext($ownerB, $csrfToken, [], '2098-06')
        );
        self::assertSame(200, $ownerAReview->status());
        self::assertStringContainsString('Synthetic groceries A', $ownerAReview->body());
        self::assertStringNotContainsString('Synthetic groceries B', $ownerAReview->body());
        self::assertSame(200, $ownerBReview->status());
        self::assertStringContainsString('Synthetic groceries B', $ownerBReview->body());
        self::assertStringNotContainsString('Synthetic groceries A', $ownerBReview->body());

        $review = $service->findForMonth($ownerA, '2098-06');

        self::assertNotNull($review);
        self::assertSame('300', (string) $review->actualAmount($lineItemA['id']));
        self::assertSame('700', (string) $review->variance($lineItemA['id']));

        $updated = $service->update($ownerA, $budgetA->id, [
            'line_items' => [
                [
                    'id' => $lineItemA['id'],
                    'name' => 'Synthetic groceries A',
                    'category' => 'Household',
                    'planned_amount' => '2000',
                ],
            ],
        ]);
        self::assertSame('2000', $updated->lineItems()[0]['planned_amount']);
        self::assertSame('300', (string) $updated->actualAmount($lineItemA['id']));
        self::assertSame('1700', (string) $updated->variance($lineItemA['id']));
        self::assertSame($seedKey, $updated->lineItems()[0]['seed_source_key']);
        self::assertSame($seedHash, $updated->lineItems()[0]['seed_payload_hash']);
        $savedPriorMonth = $service->findForMonth($ownerA, '2098-05');
        self::assertSame('2098-05', $savedPriorMonth?->yearMonth);
        self::assertSame('900', (string) $savedPriorMonth?->actualAmount($priorMonth->lineItems()[0]['id']));

        self::assertNull($repository->findByOwnerAndId($ownerA, $budgetB->id));
        self::assertSame('4000', (string) $service->findForMonth($ownerB, '2098-06')
            ?->actualAmount($lineItemB['id']));

        $ownerUpdate = $router->dispatch(
            'PUT',
            '/budgets/' . $budgetA->id,
            $this->routeContext($ownerA, $csrfToken, [
                'line_items' => [[
                    'id' => $lineItemA['id'],
                    'name' => 'Synthetic groceries A',
                    'category' => 'Household',
                    'planned_amount' => '2500',
                ]],
            ])
        );
        self::assertSame(200, $ownerUpdate->status());

        $deniedUpdate = $router->dispatch(
            'PUT',
            '/budgets/' . $budgetB->id,
            $this->routeContext($ownerA, $csrfToken, [
                'line_items' => [[
                    'id' => $lineItemB['id'],
                    'name' => 'Unauthorized edit',
                    'category' => 'Household',
                    'planned_amount' => '1',
                ]],
            ])
        );
        self::assertSame(404, $deniedUpdate->status());

        try {
            $service->update($ownerA, $budgetB->id, [
                'line_items' => [
                    [
                        'id' => $lineItemB['id'],
                        'name' => 'Unauthorized edit',
                        'category' => 'Household',
                        'planned_amount' => '1',
                    ],
                ],
            ]);
            self::fail('A cross-owner budget write was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }

        self::assertSame('5000', $service->findForMonth($ownerB, '2098-06')->lineItems()[0]['planned_amount']);

        try {
            $service->create($ownerA, [
                'year_month' => '2098-06',
                'line_items' => [
                    ['name' => 'Duplicate month', 'category' => 'Household', 'planned_amount' => '1'],
                ],
            ]);
            self::fail('A duplicate owner/month budget was accepted.');
        } catch (BudgetConflictException $exception) {
            self::assertSame('year_month', $exception->field);
        }

        $retired = $service->retireLine($ownerA, $budgetA->id, $lineItemA['id']);
        self::assertSame('retired', $retired->lineItems()[0]['status']);
        self::assertSame('2500', $retired->lineItems()[0]['planned_amount']);
        self::assertSame('300', (string) $retired->actualAmount($lineItemA['id']));
        self::assertSame('2200', (string) $retired->variance($lineItemA['id']));
        $archived = $service->archive($ownerA, $budgetA->id);
        self::assertSame('archived', $archived->status);
        self::assertSame('300', (string) $archived->actualAmount($lineItemA['id']));
        try {
            $service->update($ownerA, $budgetA->id, [
                'line_items' => [['id' => $lineItemA['id'], 'name' => 'Synthetic groceries A',
                    'category' => 'Household', 'planned_amount' => '1']],
            ]);
            self::fail('An archived budget was edited.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }

        self::assertSame('2500', $service->findForMonth($ownerA, '2098-06')->lineItems()[0]['planned_amount']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function assertSafeTarget(array $config): void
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
            self::fail('The budget integration target is not the dedicated loopback test schema.');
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
            self::fail('The budget integration connection identity is not the verified local test target.');
        }

        $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $targetGrant = false;

        foreach ($grants as $grant) {
            if (stripos($grant, 'WITH GRANT OPTION') !== false) {
                self::fail('The budget integration account has an unexpected grant option.');
            }

            if (preg_match('/\bON\s+(.+?)\s+TO\b/i', $grant, $scopeMatches) !== 1) {
                self::fail('The budget integration account has an unexpected grant format.');
            }

            $scope = trim($scopeMatches[1]);

            if ($scope === '*.*') {
                if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) !== 1) {
                    self::fail('The budget integration account has unexpected global privileges.');
                }

                continue;
            }

            if (
                preg_match('/\A`?([^`.]+)`?\.(?:`?[^`.]+`?|\*)\z/D', $scope, $matches) !== 1
                || str_replace(['\\_', '\\%'], ['_', '%'], $matches[1]) !== 'fintrack_t009_test'
            ) {
                self::fail('The budget integration account has privileges outside the target schema.');
            }

            $targetGrant = true;
        }

        if (!$targetGrant) {
            self::fail('The budget integration account has no privileges on the target schema.');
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
            'record_change_audit',
            'salary_components',
            'transactions',
            'users',
        ];
        $actualTables = array_column($tables, 'TABLE_NAME');

        if (
            $actualTables !== $expectedTables
            || count(array_filter(
                $tables,
                static fn (array $table): bool => $table['ENGINE'] === 'InnoDB' && $table['TABLE_TYPE'] === 'BASE TABLE'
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
            self::fail('The budget integration schema does not match the verified migration.');
        }

        $monthIndex = $pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.STATISTICS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'monthly_budgets' "
            . "AND INDEX_NAME = 'uq_budgets_owner_month' ORDER BY SEQ_IN_INDEX"
        )->fetchAll(PDO::FETCH_COLUMN);

        if ($monthIndex !== ['owner_id', 'year_month']) {
            self::fail('The unique owner/month constraint is missing or differs from the migration.');
        }

        $lineStatus = $pdo->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = 'budget_line_items' AND COLUMN_NAME = 'status'"
        )->fetchColumn();
        $auditAction = $pdo->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = 'record_change_audit' AND COLUMN_NAME = 'action'"
        )->fetchColumn();
        if ($lineStatus !== "enum('active','retired')"
            || $auditAction !== "enum('corrected','archived','reactivated','retired')") {
            self::fail('The budget integration schema requires the drafted 011 and 012 definitions.');
        }
    }

    private function createOwner(string $label, string $token): string
    {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified test database is unavailable.');
        }

        $email = sprintf('budget-workflow-%s-%s@invalid.example', $token, $label);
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

    private function trackBudget(\FinTrack\Domain\Finance\MonthlyBudget $budget): void
    {
        $this->createdBudgets[] = [$budget->ownerId, $budget->id];

        foreach ($budget->lineItems() as $lineItem) {
            $this->trackLineItem($budget->ownerId, $lineItem['id']);
        }
    }

    private function trackLineItem(string $ownerId, string $lineItemId): void
    {
        foreach ($this->createdLineItems as [$existingOwnerId, $existingLineItemId]) {
            if ($existingOwnerId === $ownerId && $existingLineItemId === $lineItemId) {
                return;
            }
        }

        $this->createdLineItems[] = [$ownerId, $lineItemId];
    }

    private function insertTransaction(
        string $ownerId,
        string $lineItemId,
        string $type,
        string $status,
        string $amount,
        string $date,
        string $token,
        string $label
    ): void {
        $database = $this->database;

        if ($database === null) {
            self::fail('The verified test database is unavailable.');
        }

        $notes = sprintf('T031 synthetic fixture %s %s', $token, $label);
        $this->createdTransactionNotes[] = [$ownerId, $notes];
        $database->execute(
            'INSERT INTO transactions '
            . '(owner_id, transaction_type, status, amount, date, category, budget_line_item_id, notes) '
            . 'VALUES (:owner_id, :transaction_type, :status, :amount, :date, :category, :line_item_id, :notes)',
            [
                'owner_id' => $ownerId,
                'transaction_type' => $type,
                'status' => $status,
                'amount' => $amount,
                'date' => $date,
                'category' => 'Household',
                'line_item_id' => $lineItemId,
                'notes' => $notes,
            ]
        );
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function routeContext(string $ownerId, string $csrfToken, array $body, string $yearMonth = ''): array
    {
        return [
            'session' => ['user_id' => $ownerId, 'csrf_token' => $csrfToken],
            'csrf_token' => $csrfToken,
            'csrf_request_token' => $csrfToken,
            'query' => $yearMonth === '' ? [] : ['year_month' => $yearMonth],
            'body' => $body,
        ];
    }
}
