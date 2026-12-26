<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\MonthlyBudget;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MonthlyBudgetTest extends TestCase
{
    public function testItDerivesActualsFromEligibleLinkedTransactionsAndComputesVarianceExactly(): void
    {
        $budget = new MonthlyBudget(
            '22',
            '7',
            '2026-05',
            'active',
            [
                [
                    'id' => '31',
                    'owner_id' => '7',
                    'budget_id' => '22',
                    'name' => 'Groceries',
                    'category' => 'Household',
                    'planned_amount' => '10000000000000000000',
                    'status' => 'active',
                    'seed_source_key' => 'history:budget:31',
                    'seed_payload_hash' => str_repeat('a', 64),
                ],
            ],
            [
                $this->transaction('100', '7', '31', 'expense', 'posted', '6000000000000000000', '2026-05-03'),
                $this->transaction('101', '7', '31', 'expense', 'posted', '700', '2026-05-20'),
                $this->transaction('102', '8', '31', 'expense', 'posted', '9000000000000000000', '2026-05-04'),
                $this->transaction('103', '7', '31', 'expense', 'void', '9000000000000000000', '2026-05-05'),
                $this->transaction('104', '7', '31', 'transfer', 'posted', '9000000000000000000', '2026-05-06'),
                $this->transaction('105', '7', '31', 'expense', 'posted', '9000000000000000000', '2026-04-30'),
            ]
        );

        self::assertSame('6000000000000000700', (string) $budget->actualAmount('31'));
        self::assertSame('3999999999999999300', (string) $budget->variance('31'));
        self::assertSame('history:budget:31', $budget->lineItems()[0]['seed_source_key']);
    }

    public function testZeroPlannedAmountAllowsActualsAndShowsNegativeVariance(): void
    {
        $budget = new MonthlyBudget(
            '22',
            '7',
            '2026-05',
            'active',
            [$this->lineItem('31', '7', '22', '0')],
            [$this->transaction('100', '7', '31', 'expense', 'posted', '500', '2026-05-03')]
        );

        self::assertSame('500', (string) $budget->actualAmount('31'));
        self::assertSame('-500', (string) $budget->variance('31'));
    }

    public function testItRejectsInvalidBudgetMonthsStatusesAndNegativePlans(): void
    {
        $lineItem = $this->lineItem('31', '7', '22', '100');
        $missingSeedHash = $lineItem;
        unset($missingSeedHash['seed_payload_hash']);

        foreach ([
            ['22', '7', '2026-13', 'active', [$lineItem], []],
            ['22', '7', '0000-01', 'active', [$lineItem], []],
            ['22', '7', '2026-05', 'unknown', [$lineItem], []],
            ['22', '7', '2026-05', 'active', [$this->lineItem('31', '7', '22', '-1')], []],
            ['22', '7', '2026-05', 'active', [$missingSeedHash], []],
        ] as [$id, $ownerId, $yearMonth, $status, $lineItems, $actualValues]) {
            try {
                new MonthlyBudget($id, $ownerId, $yearMonth, $status, $lineItems, $actualValues);
                self::fail('Invalid budget data was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function lineItem(string $id, string $ownerId, string $budgetId, string $planned): array
    {
        return [
            'id' => $id,
            'owner_id' => $ownerId,
            'budget_id' => $budgetId,
            'name' => 'Groceries',
            'category' => 'Household',
            'planned_amount' => $planned,
            'status' => 'active',
            'seed_source_key' => null,
            'seed_payload_hash' => null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function transaction(
        string $id,
        string $ownerId,
        string $lineItemId,
        string $type,
        string $status,
        string $amount,
        string $date
    ): array {
        return [
            'id' => $id,
            'owner_id' => $ownerId,
            'budget_line_item_id' => $lineItemId,
            'transaction_type' => $type,
            'status' => $status,
            'amount' => $amount,
            'date' => $date,
        ];
    }
}
