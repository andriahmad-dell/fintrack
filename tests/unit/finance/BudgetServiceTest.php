<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\BudgetConflictException;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Domain\Finance\BudgetValidationException;
use FinTrack\Domain\Finance\MonthlyBudget;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class BudgetServiceTest extends TestCase
{
    public function testItValidatesAndCreatesExactPlannedLineItems(): void
    {
        $repository = $this->createMock(BudgetRepository::class);
        $repository->expects(self::once())
            ->method('findByOwnerAndMonth')
            ->with('42', '2026-05')
            ->willReturn(null);
        $repository->expects(self::once())
            ->method('create')
            ->with('42', '2026-05', [
                [
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '10000000000000000000',
                ],
            ])
            ->willReturn($this->budget('10000000000000000000'));

        $budget = (new BudgetService($repository))->create('42', [
            'year_month' => '2026-05',
            'line_items' => [[
                'name' => ' Groceries ',
                'category' => ' Household ',
                'planned_amount' => '10000000000000000000',
            ]],
        ]);

        self::assertSame('10000000000000000000', $budget->lineItems()[0]['planned_amount']);
    }

    public function testItRejectsActualAndSeedFieldsFromUserRequests(): void
    {
        $repository = $this->createMock(BudgetRepository::class);
        $repository->expects(self::never())->method('create');
        $repository->expects(self::never())->method('update');

        foreach ([
            [
                'year_month' => '2026-05',
                'line_items' => [[
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '1000',
                    'actual_amount' => '10',
                ]],
            ],
            [
                'year_month' => '2026-05',
                'line_items' => [[
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '1000',
                    'seed_source_key' => 'not-user-editable',
                ]],
            ],
            [
                'year_month' => '2026-05',
                'line_items' => [[
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '-1',
                ]],
            ],
        ] as $input) {
            try {
                (new BudgetService($repository))->create('42', $input);
                self::fail('A non-planned or invalid amount was accepted.');
            } catch (BudgetValidationException $exception) {
                self::assertStringStartsWith('line_items.0', $exception->field);
            }
        }
    }

    public function testDuplicateOwnerMonthIsAConflictWithoutCreatingAnotherBudget(): void
    {
        $repository = $this->createMock(BudgetRepository::class);
        $repository->expects(self::once())
            ->method('findByOwnerAndMonth')
            ->with('42', '2026-05')
            ->willReturn($this->budget('1000'));
        $repository->expects(self::never())->method('create');

        try {
            (new BudgetService($repository))->create('42', [
                'year_month' => '2026-05',
                'line_items' => [[
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '1000',
                ]],
            ]);
            self::fail('A duplicate monthly budget was accepted.');
        } catch (BudgetConflictException $exception) {
            self::assertSame('year_month', $exception->field);
        }
    }

    public function testUpdateIsOwnerScopedAndDoesNotReplaceSeedProvenance(): void
    {
        $repository = $this->createMock(BudgetRepository::class);
        $repository->expects(self::once())
            ->method('findByOwnerAndId')
            ->with('42', '22')
            ->willReturn($this->budget('1000', 'history:budget:31'));
        $repository->expects(self::once())
            ->method('update')
            ->with('42', '22', [[
                'id' => '31',
                'name' => 'Groceries',
                'category' => 'Household',
                'planned_amount' => '1500',
            ]])
            ->willReturn($this->budget('1500', 'history:budget:31'));

        $updated = (new BudgetService($repository))->update('42', '22', [
            'line_items' => [[
                'id' => '31',
                'name' => 'Groceries',
                'category' => 'Household',
                'planned_amount' => '1500',
            ]],
        ]);

        self::assertSame('history:budget:31', $updated->lineItems()[0]['seed_source_key']);
        self::assertSame('1500', $updated->lineItems()[0]['planned_amount']);
    }

    public function testUpdateDoesNotRevealOrModifyAnotherOwnersBudget(): void
    {
        $repository = $this->createMock(BudgetRepository::class);
        $repository->expects(self::once())
            ->method('findByOwnerAndId')
            ->with('42', '22')
            ->willReturn(null);
        $repository->expects(self::never())->method('update');

        try {
            (new BudgetService($repository))->update('42', '22', [
                'line_items' => [[
                    'id' => '31',
                    'name' => 'Unauthorized',
                    'category' => 'Household',
                    'planned_amount' => '1',
                ]],
            ]);
            self::fail('A missing owner-scoped budget was updated.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
    }

    private function budget(string $planned, ?string $seedKey = null): MonthlyBudget
    {
        return new MonthlyBudget(
            '22',
            '42',
            '2026-05',
            'active',
            [[
                'id' => '31',
                'owner_id' => '42',
                'budget_id' => '22',
                'name' => 'Groceries',
                'category' => 'Household',
                'planned_amount' => $planned,
                'status' => 'active',
                'seed_source_key' => $seedKey,
                'seed_payload_hash' => $seedKey === null ? null : str_repeat('a', 64),
            ]],
            []
        );
    }
}
