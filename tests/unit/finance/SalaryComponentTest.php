<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryComponent;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SalaryComponentTest extends TestCase
{
    public function testSignedComponentTotalMatchesSalaryTakeHomeWithoutChangingValues(): void
    {
        $income = $this->income('80000', [
            $this->component('base_salary', '100000'),
            $this->component('income_tax', '-20000'),
            $this->component('take-home pay', '80000'),
        ]);

        self::assertSame([
            'component_total' => '80000',
            'take_home_amount' => '80000',
            'difference' => '0',
            'matches' => true,
        ], $income->componentReconciliation());
        self::assertSame('100000', $income->components[0]->amount);
        self::assertSame('-20000', $income->components[1]->amount);
    }

    public function testMismatchUsesExactSignedIdrArithmeticAndPreservesEnteredValues(): void
    {
        $income = $this->income('9999999999999999999', [
            $this->component('base_salary', '10000000000000000000'),
            $this->component('deductions', '-2'),
        ]);

        self::assertSame([
            'component_total' => '9999999999999999998',
            'take_home_amount' => '9999999999999999999',
            'difference' => '-1',
            'matches' => false,
        ], $income->componentReconciliation());
        self::assertSame('10000000000000000000', $income->components[0]->amount);
        self::assertSame('-2', $income->components[1]->amount);
        self::assertSame('9999999999999999999', $income->amount);
    }

    public function testTakeHomeOnlyDoesNotClaimAComponentTotalMismatch(): void
    {
        $income = $this->income('80000', [
            $this->component('take_home_pay', '80000'),
        ]);

        self::assertNull($income->componentReconciliation());
    }

    public function testComponentsAcceptZeroAndSignedAmountsButRejectInvalidValues(): void
    {
        self::assertSame('0', $this->component('bonus', '0')->amount);
        self::assertSame('-1', $this->component('adjustment', '-1')->amount);

        foreach (['1.5', '100000000000000000000'] as $amount) {
            try {
                $this->component('bonus', $amount);
                self::fail('An invalid salary component amount was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testIncomeRecordPreservesFiscalMetadataAndRejectsInvalidQuarter(): void
    {
        $income = new IncomeRecord(
            id: '12',
            ownerId: '42',
            incomeType: 'salary',
            sourceId: null,
            amount: '80000',
            earningPeriod: '2026-05',
            receivedDate: '2026-05-25',
            sourceName: 'Synthetic employer',
            notes: 'Synthetic note',
            fiscalYear: 2026,
            fiscalQuarter: 2,
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: []
        );

        self::assertSame(2026, $income->fiscalYear);
        self::assertSame(2, $income->fiscalQuarter);

        try {
            new IncomeRecord(
                id: '12',
                ownerId: '42',
                incomeType: 'salary',
                sourceId: null,
                amount: '80000',
                earningPeriod: '2026-05',
                receivedDate: null,
                sourceName: null,
                notes: null,
                fiscalYear: null,
                fiscalQuarter: 5,
                transactionId: null,
                seedSourceKey: null,
                seedPayloadHash: null,
                components: []
            );
            self::fail('An out-of-range fiscal quarter was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    private function income(string $amount, array $components): IncomeRecord
    {
        return new IncomeRecord(
            id: '12',
            ownerId: '42',
            incomeType: 'salary',
            sourceId: null,
            amount: $amount,
            earningPeriod: '2026-05',
            receivedDate: null,
            sourceName: 'Synthetic employer',
            notes: null,
            fiscalYear: null,
            fiscalQuarter: null,
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: $components
        );
    }

    private function component(string $type, string $amount): SalaryComponent
    {
        return new SalaryComponent(
            id: '1',
            ownerId: '42',
            incomeRecordId: '12',
            componentType: $type,
            amount: $amount,
            notes: null,
            seedSourceKey: null,
            seedPayloadHash: null
        );
    }
}
