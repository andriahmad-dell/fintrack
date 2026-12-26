<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Domain\Finance\SalaryComponent;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\SalaryComponentPdo;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SalaryComponentTest extends TestCase
{
    public function testOtherIncomeCorrectionAndVoidPreserveLinksAndRollBackFailedAudit(): void
    {
        $pdo = new SalaryComponentPdo();
        $pdo->salary['income_type'] = 'other';
        $pdo->components = [];
        $service = new OtherIncomeService(new OtherIncomeRepository(new Database($pdo)));
        $values = ['amount' => '90000', 'earning_period' => '2026-06', 'received_date' => '2026-06-30'];
        self::assertSame('90000', $service->correct('42', '12', $values)->amount);
        self::assertSame('void', $service->void('42', '12')->status);
        self::assertNull($pdo->salary['transaction_id']);
        $failure = new SalaryComponentPdo();
        $failure->salary['income_type'] = 'other';
        $failure->failAudit = true;
        try {
            (new OtherIncomeService(new OtherIncomeRepository(new Database($failure))))->void('42', '12');
            self::fail('Audit failure must roll back other income.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('active', $failure->salary['status']);
        self::assertSame(1, $failure->rollbacks);
    }

    public function testSalaryCorrectionAndVoidPreserveComponentsAndAuditAtomically(): void
    {
        $pdo = new SalaryComponentPdo();
        $service = new SalaryService(new SalaryRepository(new Database($pdo)));
        $input = ['amount' => '90000', 'earning_period' => '2026-06', 'received_date' => '2026-06-30',
            'components' => [['id' => '1', 'component_type' => 'base_salary', 'amount' => '90000', 'notes' => 'Private note']]];
        $corrected = $service->correct('42', '12', $input);
        self::assertSame('90000', $corrected->amount);
        self::assertSame('1', $corrected->components[0]->id);
        self::assertTrue($corrected->componentReconciliation()['matches']);
        self::assertStringNotContainsString('Private', $pdo->audit[0][':after']);
        $void = $service->void('42', '12');
        self::assertSame('void', $void->status);
        self::assertCount(1, $void->components);
        self::assertNull($void->transactionId);
        self::assertSame(2, $pdo->commits);

        $failure = new SalaryComponentPdo();
        $failure->failAudit = true;
        try {
            (new SalaryService(new SalaryRepository(new Database($failure))))->correct('42', '12', $input);
            self::fail('Audit failure must roll back salary and component changes.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Audit write failed.', $exception->getMessage());
        }
        self::assertSame('80000', $failure->salary['amount']);
        self::assertSame('80000', $failure->components[0]['amount']);
        self::assertSame(1, $failure->rollbacks);
    }

    public function testSalaryCorrectionRejectsMismatchAndProtectedOrForeignRecords(): void
    {
        $pdo = new SalaryComponentPdo();
        $service = new SalaryService(new SalaryRepository(new Database($pdo)));
        $input = ['amount' => '90000', 'earning_period' => '2026-06',
            'components' => [['id' => '1', 'component_type' => 'base_salary', 'amount' => '80000']]];
        try {
            $service->correct('42', '12', $input);
            self::fail('Mismatched components must be rejected.');
        } catch (SalaryValidationException $exception) {
            self::assertSame('components', $exception->field);
        }
        foreach (['rental', 'ledger', 'approved', 'foreign'] as $case) {
            $fixture = new SalaryComponentPdo();
            $fixture->rentalLinked = $case === 'rental';
            $fixture->salary['transaction_id'] = $case === 'ledger' ? '5' : null;
            if ($case === 'approved') {
                $fixture->review = ['id' => '9', 'owner_id' => '42', 'salary_record_id' => '12', 'approval_status' => 'approved'];
            }
            $before = [$fixture->salary, $fixture->components, $fixture->review];
            try {
                (new SalaryService(new SalaryRepository(new Database($fixture))))->void($case === 'foreign' ? '43' : '42', '12');
                self::fail('Protected income must not be voided.');
            } catch (HttpException $exception) {
                self::assertSame($case === 'foreign' ? 404 : 409, $exception->statusCode());
            }
            self::assertSame($before, [$fixture->salary, $fixture->components, $fixture->review]);
        }
        self::assertSame('80000', $pdo->salary['amount']);
    }

    public function testSalaryCorrectionsPreserveProtectedRecordsAndTheirLinks(): void
    {
        $input = ['amount' => '90000', 'earning_period' => '2026-06',
            'components' => [['id' => '1', 'component_type' => 'base_salary', 'amount' => '90000']]];
        foreach (['rental', 'ledger', 'approved', 'foreign'] as $case) {
            $pdo = new SalaryComponentPdo();
            $pdo->rentalLinked = $case === 'rental';
            $pdo->salary['transaction_id'] = $case === 'ledger' ? '5' : null;
            if ($case === 'approved') {
                $pdo->review = ['id' => '9', 'owner_id' => '42', 'salary_record_id' => '12', 'approval_status' => 'approved'];
            }
            $before = [$pdo->salary, $pdo->components, $pdo->review, $pdo->audit];
            try {
                (new SalaryService(new SalaryRepository(new Database($pdo))))->correct($case === 'foreign' ? '43' : '42', '12', $input);
                self::fail('Protected salary correction must fail.');
            } catch (HttpException $exception) {
                self::assertSame($case === 'foreign' ? 404 : 409, $exception->statusCode());
            }
            self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review, $pdo->audit]);
            self::assertSame(0, $pdo->commits);
            foreach ($pdo->statements as $statement) {
                self::assertFalse(str_starts_with($statement, 'UPDATE '));
                self::assertFalse(str_starts_with($statement, 'INSERT '));
            }
        }
    }

    public function testOtherIncomeCorrectionsAndVoidsProtectRentalAndLedgerLinks(): void
    {
        foreach (['rental', 'ledger'] as $case) {
            foreach (['correct', 'void'] as $operation) {
                $pdo = new SalaryComponentPdo();
                $pdo->salary['income_type'] = 'other';
                $pdo->components = [];
                $pdo->rentalLinked = $case === 'rental';
                $pdo->salary['transaction_id'] = $case === 'ledger' ? '5' : null;
                $before = [$pdo->salary, $pdo->audit];
                $service = new OtherIncomeService(new OtherIncomeRepository(new Database($pdo)));
                try {
                    if ($operation === 'correct') {
                        $service->correct('42', '12', ['amount' => '90000', 'earning_period' => '2026-06', 'received_date' => '2026-06-30']);
                    } else {
                        $service->void('42', '12');
                    }
                    self::fail('Linked income must remain unchanged.');
                } catch (HttpException $exception) {
                    self::assertSame(409, $exception->statusCode());
                }
                self::assertSame($before, [$pdo->salary, $pdo->audit]);
                self::assertSame(0, $pdo->commits);
            }
        }
    }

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

    public function testApprovedPayslipComponentAdditionDoesNotMutateSalaryOrReview(): void
    {
        $pdo = new SalaryComponentPdo();
        $pdo->review = ['id' => '9', 'owner_id' => '42', 'salary_record_id' => '12',
            'approval_status' => 'approved', 'source_status' => 'deleted'];
        $service = new SalaryService(new SalaryRepository(new Database($pdo)));
        $before = [$pdo->salary, $pdo->components, $pdo->review];
        try {
            $service->addComponent('42', '12', ['component_type' => 'bonus', 'amount' => '5000']);
            self::fail('An approved salary must not accept another component.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review]);
        self::assertSame(1, $pdo->rollbacks);
        self::assertSame(0, $pdo->commits);
        self::assertCount(2, $pdo->statements);
        self::assertStringContainsString('FOR UPDATE', $pdo->statements[0]);
    }

    public function testManualSalaryAcceptsAnAdditionalComponent(): void
    {
        $pdo = new SalaryComponentPdo();
        $income = (new SalaryService(new SalaryRepository(new Database($pdo))))
            ->addComponent('42', '12', ['component_type' => 'bonus', 'amount' => '5000']);
        self::assertSame('80000', $income->amount);
        self::assertSame('85000', $income->componentReconciliation()['component_total']);
        self::assertCount(2, $pdo->components);
        self::assertNull($pdo->review);
        self::assertSame(1, $pdo->commits);
        self::assertCount(1, $pdo->audit);
    }

    public function testComponentAdditionRejectsLinkedSalaryAndRollsBackOnAuditFailure(): void
    {
        foreach (['rental', 'ledger', 'audit'] as $case) {
            $pdo = new SalaryComponentPdo();
            $pdo->rentalLinked = $case === 'rental';
            $pdo->salary['transaction_id'] = $case === 'ledger' ? '5' : null;
            $pdo->failAudit = $case === 'audit';
            $before = [$pdo->salary, $pdo->components, $pdo->review];
            try {
                (new SalaryService(new SalaryRepository(new Database($pdo))))->addComponent(
                    '42',
                    '12',
                    ['component_type' => 'bonus', 'amount' => '5000']
                );
                self::fail('Linked or unaudited additions must fail.');
            } catch (\RuntimeException $exception) {
                if ($case !== 'audit') {
                    self::assertInstanceOf(HttpException::class, $exception);
                    self::assertSame(409, $exception->statusCode());
                } else {
                    self::assertSame('Audit write failed.', $exception->getMessage());
                }
            }
            self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review]);
            self::assertSame(1, $pdo->rollbacks);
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
