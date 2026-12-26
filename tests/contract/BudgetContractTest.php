<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\MonthlyBudget;
use FinTrack\Domain\Finance\BudgetConflictException;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Domain\Finance\BudgetValidationException;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class BudgetContractTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testCreateContractReturnsPersistedBudgetAndActualIsDerived(): void
    {
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())
            ->method('create')
            ->with(self::OWNER_ID, [
                'year_month' => '2026-05',
                'line_items' => [
                    ['name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1000'],
                ],
            ])
            ->willReturn($this->budget());

        $response = $this->router($service)->dispatch(
            'POST',
            '/budgets',
            $this->context([
                'year_month' => '2026-05',
                'line_items' => [
                    ['name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1000'],
                ],
            ])
        );

        self::assertSame(201, $response->status());
        self::assertSame(
            [
                'budget' => [
                    'id' => '22',
                    'year_month' => '2026-05',
                    'status' => 'active',
                    'line_items' => [
                        [
                            'id' => '31',
                            'name' => 'Groceries',
                            'category' => 'Household',
                            'planned_amount' => '1000',
                            'status' => 'active',
                            'actual_amount' => '300',
                            'variance' => '700',
                        ],
                    ],
                ],
            ],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testCreateContractReturnsConflictForDuplicateOwnerMonth(): void
    {
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())
            ->method('create')
            ->willThrowException(new BudgetConflictException(
                'year_month',
                'A budget already exists for this month.'
            ));

        $response = $this->router($service)->dispatch(
            'POST',
            '/budgets',
            $this->context([
                'year_month' => '2026-05',
                'line_items' => [
                    ['name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1000'],
                ],
            ])
        );

        self::assertSame(409, $response->status());
        self::assertSame(
            ['error' => ['field' => 'year_month', 'message' => 'A budget already exists for this month.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testCreateContractReturnsFieldAssociatedValidationError(): void
    {
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())
            ->method('create')
            ->willThrowException(new BudgetValidationException('year_month', 'Select a valid budget month.'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/budgets',
            $this->context([
                'year_month' => '2026-13',
                'line_items' => [
                    ['name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1000'],
                ],
            ])
        );

        self::assertSame(422, $response->status());
        self::assertSame(
            ['error' => ['field' => 'year_month', 'message' => 'Select a valid budget month.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testUpdateContractChangesPlannedValuesWithoutAcceptingActuals(): void
    {
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())
            ->method('update')
            ->with(self::OWNER_ID, '22', [
                'line_items' => [
                    ['id' => '31', 'name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1500'],
                ],
            ])
            ->willReturn($this->budget('1500', '300'));

        $response = $this->router($service)->dispatch(
            'PUT',
            '/budgets/22',
            $this->context([
                'line_items' => [
                    [
                        'id' => '31',
                        'name' => 'Groceries',
                        'category' => 'Household',
                        'planned_amount' => '1500',
                    ],
                ],
            ])
        );

        self::assertSame(200, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('1500', $payload['budget']['line_items'][0]['planned_amount']);
        self::assertSame('300', $payload['budget']['line_items'][0]['actual_amount']);
        self::assertSame('1200', $payload['budget']['line_items'][0]['variance']);
    }

    public function testReviewRouteRendersReadOnlyActualsAndApprovedVariance(): void
    {
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())
            ->method('findForMonth')
            ->with(self::OWNER_ID, '2026-05')
            ->willReturn($this->budget());

        $response = $this->router($service)->dispatch(
            'GET',
            '/budgets?year_month=2026-05',
            $this->context([])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Actual spending and variance', $response->body());
        self::assertStringContainsString('Rp 1.000', $response->body());
        self::assertStringContainsString('Rp 300', $response->body());
        self::assertStringContainsString('Rp 700', $response->body());
        self::assertStringNotContainsString('name="actual_amount"', $response->body());
    }

    public function testArchivedBudgetIsReadOnlyAndStillDisplaysActuals(): void
    {
        $original = $this->budget();
        $archived = new MonthlyBudget(
            $original->id,
            $original->ownerId,
            $original->yearMonth,
            'archived',
            $original->lineItems(),
            $original->actualValues()
        );
        $service = $this->createMock(BudgetService::class);
        $service->method('findForMonth')->willReturn($archived);
        $service->method('update')->willThrowException(new HttpException(409, 'Archived budgets cannot be edited.'));
        $router = $this->router($service);
        $response = $router->dispatch('GET', '/budgets?year_month=2026-05', $this->context([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Rp 300', $response->body());
        self::assertStringNotContainsString('data-budget-form', $response->body());
        self::assertSame(409, $router->dispatch('PUT', '/budgets/22', $this->context([
            'line_items' => [['id' => '31', 'name' => 'Groceries', 'category' => 'Household', 'planned_amount' => '1500']],
        ]))->status());
    }

    public function testRetireLineContractPreservesPlannedAndActualValues(): void
    {
        $original = $this->budget();
        $items = $original->lineItems();
        $items[0]['status'] = 'retired';
        $retired = new MonthlyBudget('22', self::OWNER_ID, '2026-05', 'active', $items, $original->actualValues());
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::once())->method('retireLine')->with(self::OWNER_ID, '22', '31')->willReturn($retired);
        $response = $this->router($service)->dispatch('POST', '/budgets/22/lines/31/retire', $this->context([]));
        self::assertSame(200, $response->status());
        $line = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['budget']['line_items'][0];
        self::assertSame('retired', $line['status']);
        self::assertSame('1000', $line['planned_amount']);
        self::assertSame('300', $line['actual_amount']);
        self::assertSame('700', $line['variance']);
    }

    public function testRetiredLinesRemainVisibleButAreNotEditable(): void
    {
        $original = $this->budget();
        $items = $original->lineItems();
        $items[0]['status'] = 'retired';
        $service = $this->createMock(BudgetService::class);
        $service->method('findForMonth')->willReturn(new MonthlyBudget(
            '22',
            self::OWNER_ID,
            '2026-05',
            'active',
            $items,
            $original->actualValues()
        ));
        $response = $this->router($service)->dispatch('GET', '/budgets?year_month=2026-05', $this->context([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Status: retired', $response->body());
        self::assertStringContainsString('Rp 300', $response->body());
        self::assertStringNotContainsString('data-budget-retire', $response->body());
        self::assertStringNotContainsString('data-line-item-id', $response->body());
    }

    public function testArchiveContractIsOwnerScopedAndRetainsActuals(): void
    {
        $original = $this->budget();
        $archived = new MonthlyBudget(
            $original->id,
            $original->ownerId,
            $original->yearMonth,
            'archived',
            $original->lineItems(),
            $original->actualValues()
        );
        $service = $this->createMock(BudgetService::class);
        $service->expects(self::exactly(2))->method('archive')
            ->willReturnCallback(static function (string $owner, string $id) use ($archived): MonthlyBudget {
                self::assertSame(self::OWNER_ID, $owner);
                if ($id !== '22') {
                    throw new HttpException(404, 'The budget was not found.');
                }
                return $archived;
            });
        $router = $this->router($service);
        $response = $router->dispatch('POST', '/budgets/22/archive', $this->context([]));
        self::assertSame(200, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('archived', $payload['budget']['status']);
        self::assertSame('300', $payload['budget']['line_items'][0]['actual_amount']);
        self::assertSame(404, $router->dispatch('POST', '/budgets/999/archive', $this->context([]))->status());
        self::assertSame(419, $router->dispatch('POST', '/budgets/22/archive', ['body' => []])->status());
    }

    private function router(BudgetService $service): Router
    {
        $controller = new \FinTrack\Http\Controllers\BudgetController($service);
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        $controller->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function context(array $body): array
    {
        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'csrf_token' => self::CSRF_TOKEN,
            'query' => ['year_month' => '2026-05'],
            'body' => $body,
        ];
    }

    private function budget(string $planned = '1000', string $actual = '300'): MonthlyBudget
    {
        return new MonthlyBudget(
            '22',
            self::OWNER_ID,
            '2026-05',
            'active',
            [[
                'id' => '31',
                'owner_id' => self::OWNER_ID,
                'budget_id' => '22',
                'name' => 'Groceries',
                'category' => 'Household',
                'planned_amount' => $planned,
                'status' => 'active',
                'seed_source_key' => null,
                'seed_payload_hash' => null,
            ]],
            [[
                'id' => '90',
                'owner_id' => self::OWNER_ID,
                'budget_line_item_id' => '31',
                'transaction_type' => 'expense',
                'status' => 'posted',
                'amount' => $actual,
                'date' => '2026-05-12',
            ]]
        );
    }
}
