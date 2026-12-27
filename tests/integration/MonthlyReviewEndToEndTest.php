<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Controllers\AccountController;
use FinTrack\Http\Controllers\BillController;
use FinTrack\Http\Controllers\BudgetController;
use FinTrack\Http\Controllers\ContributionController;
use FinTrack\Http\Controllers\GoalController;
use FinTrack\Http\Controllers\ReportController;
use FinTrack\Http\Controllers\SalaryController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\AccountRepository;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Persistence\ZakatRepository;
use FinTrack\Tests\Support\CloseoutMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class MonthlyReviewEndToEndTest extends TestCase
{
    private ?PDO $pdo = null;
    private ?Database $database = null;
    private string $owner = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_CLOSEOUT_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_CLOSEOUT_T021_APPROVED') !== '1') {
            self::markTestSkipped('T145 requires separate T021 fixture approval.');
        }
        $this->pdo = CloseoutMySqlTarget::connect();
        CloseoutMySqlTarget::assertEmpty($this->pdo);
        $this->database = new Database($this->pdo);
        $this->database->execute(
            "INSERT INTO users(email,status,created_at) "
            . "VALUES('closeout-owner@example.test','active','2026-01-01 00:00:00')"
        );
        $this->owner = (string) $this->pdo->lastInsertId();
    }

    public function testEnterReloadAndPersistMonthlyReviewExactTotals(): void
    {
        $database = $this->database;
        self::assertNotNull($database);
        $auth = new AuthMiddleware();
        $csrf = str_repeat('a', 64);
        $context = static fn (array $body = [], array $query = []): array => [
            'session' => ['user_id' => 'OWNER', 'csrf_token' => $csrf],
            'csrf_request_token' => $csrf,
            'body' => $body,
            'query' => $query,
        ];
        $context = fn (array $body = [], array $query = []): array => [
            'session' => ['user_id' => $this->owner, 'csrf_token' => $csrf],
            'csrf_request_token' => $csrf,
            'body' => $body,
            'query' => $query,
        ];

        $router = new Router();
        $accountService = new AccountService(new AccountRepository($database));
        (new AccountController($accountService, $auth))->registerRoutes($router);
        $salaryService = new SalaryService(new SalaryRepository($database));
        (new SalaryController($salaryService, $auth))->registerRoutes($router);
        $billService = new BillService(new BillRepository($database));
        (new BillController($billService, $auth))->registerRoutes($router);
        $budgetService = new BudgetService(new BudgetRepository($database));
        (new BudgetController($budgetService, $auth))->registerRoutes($router);
        $goalService = new GoalService(new GoalRepository($database));
        (new GoalController($goalService, $auth))->registerRoutes($router);
        $contributionRepository = new ContributionRepository($database);
        $contributionService = new ContributionService($contributionRepository);
        $zakatService = new ZakatWorkflowService(new ZakatRepository($database), $contributionService);
        (new ContributionController(
            $contributionService,
            new RecordCorrectionService($contributionRepository),
            $billService,
            $auth,
            $goalService,
            $zakatService
        ))->registerRoutes($router);
        (new ReportController(new ReportService(new ReportRepository($database)), $auth))->registerRoutes($router);

        $account = $router->dispatch('POST', '/accounts', $context([
            'name' => 'Synthetic Closeout Bank',
            'provider' => 'Synthetic',
            'account_type' => 'bank',
            'identifier_masked' => '****4321',
            'opening_balance' => '10000',
            'opening_date' => '2026-05-01',
            'seed_account_key' => 't145-account',
        ]));
        if ($account->status() !== 201) {
            self::fail('Account route failed: ' . $account->body());
        }
        $accountId = (string) json_decode($account->body(), true, flags: JSON_THROW_ON_ERROR)['account']['id'];

        $salary = $router->dispatch('POST', '/income', $context([
            'amount' => '5000',
            'earning_period' => '2026-05',
            'received_date' => '2026-05-10',
            'source_name' => 'Synthetic salary',
            'notes' => 'Monthly closeout fixture',
            'components' => [],
        ]));
        if ($salary->status() !== 201) {
            self::fail('Salary route failed: ' . $salary->body());
        }

        $budget = $router->dispatch('POST', '/budgets', $context([
            'year_month' => '2026-05',
            'line_items' => [
                ['name' => 'Synthetic groceries', 'category' => 'Household', 'planned_amount' => '1000'],
            ],
        ]));
        if ($budget->status() !== 201) {
            self::fail('Budget route failed: ' . $budget->body());
        }
        $budgetPayload = json_decode($budget->body(), true, flags: JSON_THROW_ON_ERROR);
        $lineId = (string) $budgetPayload['budget']['line_items'][0]['id'];

        $bill = $router->dispatch('POST', '/bills', $context([
            'name' => 'Synthetic electricity',
            'category' => 'Household',
            'due_date' => '2026-05-15',
            'notes' => null,
        ]));
        self::assertSame(201, $bill->status());

        $expense = $router->dispatch('POST', '/transactions', $context([
            'transaction_type' => 'expense',
            'status' => 'posted',
            'amount' => '300',
            'date' => '2026-05-20',
            'category' => 'Household',
            'account_id' => $accountId,
            'budget_line_item_id' => $lineId,
        ]));
        self::assertSame(201, $expense->status());

        $goal = $router->dispatch('POST', '/goals', $context([
            'name' => 'Synthetic emergency goal',
            'target_amount' => '1000',
            'target_date' => '2026-12-31',
        ]));
        self::assertSame(201, $goal->status());

        $contribution = $router->dispatch('POST', '/contributions', $context([
            'category' => 'zakat',
            'amount' => '50',
            'date' => '2026-05-22',
            'unallocated' => true,
        ]));
        self::assertSame(201, $contribution->status());

        $first = $router->dispatch('GET', '/reports', $context([], [
            'period' => '2026-05',
            'income_basis' => 'received_date',
            'bill_basis' => 'due_date',
        ]));
        self::assertSame(200, $first->status());
        self::assertStringContainsString('Rp 5.000', $first->body());
        self::assertStringContainsString('Rp 350', $first->body());
        self::assertStringContainsString('Rp 1.000', $first->body());
        self::assertStringContainsString('Rp 300', $first->body());
        self::assertStringContainsString('Rp 50', $first->body());
        self::assertStringContainsString('2026-05-01 to 2026-05-31', $first->body());

        $reloaded = $router->dispatch('GET', '/reports', $context([], [
            'period' => '2026-05',
            'income_basis' => 'received_date',
            'bill_basis' => 'due_date',
        ]));
        self::assertSame(200, $reloaded->status());
        self::assertSame($first->body(), $reloaded->body());
    }

    protected function tearDown(): void
    {
        try {
            if ($this->database !== null) {
                $database = $this->database;
                foreach ([
                    'contribution_audit','contributions','goal_progress_entries','goals',
                    'report_periods','transactions','bills','bill_series','salary_components',
                    'income_records','budget_line_items','monthly_budgets','balance_snapshots','accounts',
                ] as $table) {
                    $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $this->owner]);
                }
                $database->execute('DELETE FROM user_profiles WHERE owner_id = :owner', ['owner' => $this->owner]);
                $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $this->owner]);
            }
        } finally {
            $this->database = null;
            $this->pdo = null;
            if (getenv('FINTRACK_CLOSEOUT_MYSQL_INTEGRATION') === '1'
                && getenv('FINTRACK_CLOSEOUT_T021_APPROVED') === '1') {
                CloseoutMySqlTarget::assertEmpty(CloseoutMySqlTarget::connect());
            }
            parent::tearDown();
        }
    }
}
