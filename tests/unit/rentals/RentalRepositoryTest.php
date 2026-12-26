<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Persistence\Database;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RentalRepositoryTest extends TestCase
{
    public function testRejectsMissingAccountChoiceBeforeOpeningTransaction(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordNewRentPayment('42', '7', '9', '100', '2026-03-10', null, false);
            self::fail('An explicit account or unallocated choice is required.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $pdo->beginCount);
        }
    }

    public function testFailureAfterTransactionInsertRollsBackEntirePayment(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->failIncomeInsert = true;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordNewRentPayment('42', '7', '9', '100', '2026-03-10', null, true);
            self::fail('The synthetic failure must be propagated.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic income failure', $exception->getMessage());
        }

        self::assertSame(1, $pdo->beginCount);
        self::assertSame(1, $pdo->rollbackCount);
        self::assertSame(0, $pdo->commitCount);
        self::assertTrue($pdo->insertedTransaction);
    }

    public function testCreatesCanonicalRecordsAndNullsSummaryLinksForSecondInstallment(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->payments = [[
            'id' => '11', 'owner_id' => '42', 'property_id' => '7', 'charge_id' => '9',
            'amount' => '400', 'movement_date' => '2026-03-05', 'income_record_id' => '21', 'transaction_id' => '22',
        ]];
        $repository = new RentalRepository(new Database($pdo));
        $payment = $repository->recordNewRentPayment('42', '7', '9', '100', '2026-03-10', null, true);

        self::assertSame('33', $payment->id);
        self::assertSame('32', $payment->incomeRecordId);
        self::assertSame('31', $payment->transactionId);
        self::assertSame(1, $pdo->commitCount);
        self::assertSame(0, $pdo->rollbackCount);
        $updates = array_values(array_filter(
            $pdo->executed,
            static fn (array $statement): bool => str_starts_with($statement['sql'], 'UPDATE rental_charges')
        ));
        self::assertCount(1, $updates);
        self::assertSame('500', $updates[0]['parameters'][':paid_amount']);
        self::assertNull($updates[0]['parameters'][':income_record_id']);
        self::assertNull($updates[0]['parameters'][':transaction_id']);
    }

    public function testRejectsMissingOwnerScopedChargeBeforeWrites(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->chargeExists = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordNewRentPayment('43', '7', '9', '100', '2026-03-10', null, true);
            self::fail('An inaccessible charge must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertFalse($pdo->insertedTransaction);
        self::assertSame(1, $pdo->rollbackCount);
        self::assertStringContainsString('owner_id = :owner_id AND property_id = :property_id', $pdo->executed[0]['sql']);
        self::assertSame('43', $pdo->executed[0]['parameters'][':owner_id']);
        self::assertSame('7', $pdo->executed[0]['parameters'][':property_id']);
    }

    public function testRejectsOverpaymentBeforeWrites(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordNewRentPayment('42', '7', '9', '1001', '2026-03-10', null, true);
            self::fail('An overpayment must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertFalse($pdo->insertedTransaction);
        }
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testVacancyOverlapIsRejectedAfterLockingTheProperty(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->activeLeaseOverlap = true;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createVacancy('42', '7', '2026-03-10', null);
            self::fail('An overlapping active lease must prevent the vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        self::assertStringContainsString('FROM rental_properties', $pdo->executed[0]['sql']);
        self::assertStringContainsString('FOR UPDATE', $pdo->executed[0]['sql']);
        self::assertSame('42', $pdo->executed[0]['parameters'][':owner_id']);
        self::assertSame(1, $pdo->rollbackCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'INSERT')));
    }

    public function testActiveLeaseCannotBeCreatedOverExistingVacancy(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->vacancyOverlap = true;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createLease('42', '7', '3', '2026-03-10', null, '1000', 'monthly', 'active', null);
            self::fail('An active lease must not overlap a vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        self::assertStringContainsString('FOR UPDATE', $pdo->executed[0]['sql']);
        self::assertSame(1, $pdo->rollbackCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'INSERT')));
    }

    public function testMixedCaseActiveLeaseCannotBypassVacancyCheck(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->vacancyOverlap = true;
        try {
            (new RentalRepository(new Database($pdo)))->createLease(
                '42',
                '7',
                '3',
                '2026-03-10',
                null,
                '1000',
                'monthly',
                'Active',
                null
            );
            self::fail('An active lease must not overlap a vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testVacancyCreationRequiresOwnedProperty(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->propertyExists = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createVacancy('43', '7', '2026-03-10', '2026-03-20');
            self::fail('A foreign property must not be writable.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'INSERT')));
    }

    public function testPropertyUpdateKeepsTypeAndChecksOwner(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));
        $property = $repository->updateProperty('42', '7', 'House', 'occupied', null);
        self::assertSame('house', $property->propertyType);
        self::assertSame('occupied', $property->occupancyStatus);
        self::assertSame('42', $pdo->executed[0]['parameters'][':owner_id']);
        self::assertStringContainsString('FOR UPDATE', $pdo->executed[0]['sql']);

        $pdo = new RentalRecordingPdo();
        $pdo->propertyExists = false;
        try {
            (new RentalRepository(new Database($pdo)))->updateProperty('43', '7', 'House', 'occupied', null);
            self::fail('A foreign property update must fail.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testCreatesVacancyWithInclusiveOverlapQuery(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));
        $vacancy = $repository->createVacancy('42', '7', '2026-03-10', '2026-03-20');

        self::assertSame('31', $vacancy->id);
        self::assertSame(1, $pdo->commitCount);
        self::assertStringContainsString('end_date >= :start_date', $pdo->executed[1]['sql']);
        self::assertStringContainsString('start_date <= :end_date', $pdo->executed[1]['sql']);
        self::assertSame('2026-03-10', $pdo->executed[1]['parameters'][':start_date']);
        self::assertSame('2026-03-20', $pdo->executed[1]['parameters'][':end_date']);
    }

    public function testLeaseCreationRequiresOwnedTenant(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->tenantExists = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createLease('42', '7', '3', '2026-03-10', null, '1000', 'monthly', 'active', null);
            self::fail('A foreign tenant must not be linked.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'INSERT')));
    }

    public function testLeaseUpdateIsOwnerAndPropertyScoped(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        $lease = $repository->updateLease(
            '42',
            '7',
            '8',
            '3',
            '2026-03-10',
            '2027-03-09',
            '1200',
            'monthly',
            'active',
            null
        );

        self::assertSame('8', $lease->id);
        $updates = array_values(array_filter(
            $pdo->executed,
            static fn (array $statement): bool => str_starts_with($statement['sql'], 'UPDATE rental_leases')
        ));
        self::assertCount(1, $updates);
        self::assertSame('42', $updates[0]['parameters'][':owner_id']);
        self::assertSame('7', $updates[0]['parameters'][':property_id']);
        self::assertSame('8', $updates[0]['parameters'][':id']);
        self::assertSame(1, $pdo->commitCount);
    }

    public function testLeaseUpdateRejectsOverlapAndForeignLease(): void
    {
        foreach (['vacancyOverlap', 'missingLease'] as $condition) {
            $pdo = new RentalRecordingPdo();
            $pdo->vacancyOverlap = $condition === 'vacancyOverlap';
            $pdo->leaseExists = $condition !== 'missingLease';
            $repository = new RentalRepository(new Database($pdo));
            try {
                $repository->updateLease(
                    '42',
                    '7',
                    '8',
                    '3',
                    '2026-03-10',
                    null,
                    '1200',
                    'monthly',
                    'active',
                    null
                );
                self::fail('An invalid lease update was accepted.');
            } catch (HttpException $exception) {
                self::assertSame($condition === 'vacancyOverlap' ? 409 : 404, $exception->statusCode());
            }
            self::assertSame(1, $pdo->rollbackCount);
            self::assertCount(0, array_filter(
                $pdo->executed,
                static fn (array $statement): bool => str_starts_with($statement['sql'], 'UPDATE rental_leases')
            ));
        }
    }

    public function testDepositRefundCreatesLiabilityMovementAndClearsMultipleMovementSummary(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->depositMovements = [[
            'id' => '11', 'owner_id' => '42', 'property_id' => '7', 'deposit_id' => '5',
            'kind' => 'deposit_receipt', 'amount' => '1000', 'movement_date' => '2026-03-01', 'transaction_id' => '22',
        ]];
        $repository = new RentalRepository(new Database($pdo));
        $movement = $repository->recordNewDepositMovement('42', '7', '5', 'refund', '400', '2026-04-04', null, true);

        self::assertSame('refund', $movement->direction);
        self::assertSame('31', $movement->transactionId);
        self::assertSame('32', $movement->id);
        self::assertSame(1, $pdo->commitCount);
        $transactions = array_values(array_filter($pdo->executed, static fn (array $s): bool => str_starts_with($s['sql'], 'INSERT INTO transactions')));
        self::assertSame('rental_deposit_refund', $transactions[0]['parameters'][':type']);
        $updates = array_values(array_filter($pdo->executed, static fn (array $s): bool => str_starts_with($s['sql'], 'UPDATE rental_deposits')));
        self::assertSame('400', $updates[0]['parameters'][':refunded_amount']);
        self::assertNull($updates[0]['parameters'][':transaction_id']);
    }

    public function testDepositRefundAboveReceiptsRollsBackBeforeCanonicalInsert(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordNewDepositMovement('42', '7', '5', 'refund', '1', '2026-04-04', null, true);
            self::fail('A refund cannot exceed the amount received.');
        } catch (InvalidArgumentException) {
            self::assertFalse($pdo->insertedTransaction);
        }
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testChargeCannotLinkLeaseFromAnotherProperty(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->leaseExists = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createCharge('42', '7', '8', '2026-03-01', '1000');
            self::fail('A lease outside the property must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'INSERT')));
    }

    public function testCreatesPendingDepositUnderOwnedLease(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));
        $deposit = $repository->createDeposit('42', '7', '8', '1000', 'Synthetic deposit');

        self::assertSame('31', $deposit->id);
        self::assertSame('0', $deposit->receivedAmount());
        self::assertSame(1, $pdo->commitCount);
        $leaseQuery = array_values(array_filter($pdo->executed, static fn (array $statement): bool => str_contains($statement['sql'], 'FROM rental_leases')));
        self::assertSame('42', $leaseQuery[0]['parameters'][':owner_id']);
        self::assertSame('7', $leaseQuery[0]['parameters'][':property_id']);
    }

    public function testTenantAliasRemovalPreservesRecords(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));
        $tenant = $repository->clearTenantAlias('42', '3');

        self::assertNull($tenant->alias);
        self::assertSame(1, $pdo->commitCount);
        $updates = array_values(array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'UPDATE rental_tenants')));
        self::assertCount(1, $updates);
        self::assertStringContainsString('alias = NULL', $updates[0]['sql']);
        self::assertSame('42', $updates[0]['parameters'][':owner_id']);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $statement): bool => str_starts_with($statement['sql'], 'DELETE')));
    }

    public function testTenantAliasCannotBeRemovedAcrossOwners(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->tenantExists = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->clearTenantAlias('43', '3');
            self::fail('A foreign tenant must not be changed.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testPaidSharedCostCreatesOneExpenseAndExplicitAllocations(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));
        $cost = $repository->createCost('42', '7', 'Repairs', '1000', '2026-03-31', '2026-04-04', null, null, null, true, [
            ['property_id' => '7', 'amount' => '400'],
            ['property_id' => '8', 'amount' => '300'],
        ], null);

        self::assertSame('31', $cost->transactionId);
        self::assertSame('33', $cost->id);
        self::assertCount(2, $cost->allocations);
        self::assertSame(1, $pdo->commitCount);
        $transactions = array_values(array_filter($pdo->executed, static fn (array $s): bool => str_starts_with($s['sql'], 'INSERT INTO transactions')));
        self::assertCount(1, $transactions);
        self::assertSame('expense', $transactions[0]['parameters'][':type']);
        $allocations = array_values(array_filter($pdo->executed, static fn (array $s): bool => str_starts_with($s['sql'], 'INSERT INTO rental_cost_allocations')));
        self::assertCount(2, $allocations);
        self::assertSame('400', $allocations[0]['parameters'][':amount']);
        self::assertSame('300', $allocations[1]['parameters'][':amount']);
    }

    public function testRejectsSharedCostOverAllocationBeforeWriting(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createCost('42', '7', 'Repairs', '1000', '2026-03-31', '2026-04-04', null, null, null, true, [
                ['property_id' => '7', 'amount' => '600'],
                ['property_id' => '8', 'amount' => '500'],
            ], null);
            self::fail('Allocations must not exceed the expense.');
        } catch (InvalidArgumentException) {
            self::assertFalse($pdo->insertedTransaction);
        }
        self::assertSame(0, $pdo->beginCount);
    }

    public function testRejectsExistingExpenseWithDifferentAmount(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->createCost('42', '7', 'Repairs', '1000', '2026-03-31', '2026-04-04', '99', null, null, false, [], null);
            self::fail('An incompatible expense must not be linked.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        self::assertFalse($pdo->insertedTransaction);
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testExistingRentIncomeLinksWithoutCreatingAnotherCanonicalMovement(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->incomeTransaction = true;
        $repository = new RentalRepository(new Database($pdo));
        $payment = $repository->recordLinkedRentPayment('42', '7', '9', '100', '2026-03-10', '21', '22');

        self::assertSame('21', $payment->incomeRecordId);
        self::assertSame('22', $payment->transactionId);
        self::assertSame(1, $pdo->commitCount);
        self::assertCount(0, array_filter($pdo->executed, static fn (array $s): bool =>
            str_starts_with($s['sql'], 'INSERT INTO transactions') || str_starts_with($s['sql'], 'INSERT INTO income_records')));
    }

    public function testExistingRentIncomeMustMatchTransactionAndOwner(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->incomeTransaction = false;
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordLinkedRentPayment('42', '7', '9', '100', '2026-03-10', '21', '22');
            self::fail('An incompatible canonical income must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
        self::assertFalse($pdo->insertedTransaction);
    }

    public function testExistingDepositMovementLinksWithoutCreatingAnotherTransaction(): void
    {
        $pdo = new RentalRecordingPdo();
        $pdo->depositTransaction = true;
        $repository = new RentalRepository(new Database($pdo));
        $movement = $repository->recordLinkedDepositMovement('42', '7', '5', 'receipt', '1000', '2026-03-10', '22');

        self::assertSame('22', $movement->transactionId);
        self::assertSame(1, $pdo->commitCount);
        self::assertFalse($pdo->insertedTransaction);
        $updates = array_values(array_filter($pdo->executed, static fn (array $s): bool => str_starts_with($s['sql'], 'UPDATE rental_deposits')));
        self::assertSame('22', $updates[0]['parameters'][':transaction_id']);
    }

    public function testDepositLinkRejectsNonLiabilityTransaction(): void
    {
        $pdo = new RentalRecordingPdo();
        $repository = new RentalRepository(new Database($pdo));

        try {
            $repository->recordLinkedDepositMovement('42', '7', '5', 'receipt', '1000', '2026-03-10', '22');
            self::fail('A non-liability transaction must not be linked as a deposit.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        self::assertSame(1, $pdo->rollbackCount);
        self::assertFalse($pdo->insertedTransaction);
    }
}

final class RentalRecordingPdo extends PDO
{
    public int $beginCount = 0;
    public int $rollbackCount = 0;
    public int $commitCount = 0;
    public bool $active = false;
    public bool $failIncomeInsert = false;
    public bool $insertedTransaction = false;
    public bool $chargeExists = true;
    public bool $propertyExists = true;
    public bool $tenantExists = true;
    public bool $activeLeaseOverlap = false;
    public bool $vacancyOverlap = false;
    public bool $leaseExists = true;
    public bool $incomeTransaction = false;
    public bool $depositTransaction = false;
    public int $lastId = 30;
    public array $payments = [];
    public array $depositMovements = [];
    public array $executed = [];

    public function __construct()
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RentalRecordingStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        $this->beginCount++;
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        $this->commitCount++;
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->rollbackCount++;
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }
}

final class RentalRecordingStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private RentalRecordingPdo $pdo, private string $sql)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->executed[] = ['sql' => $this->sql, 'parameters' => $this->parameters];
        if (str_starts_with($this->sql, 'INSERT INTO transactions')) {
            $this->pdo->insertedTransaction = true;
        }
        if ($this->pdo->failIncomeInsert && str_starts_with($this->sql, 'INSERT INTO income_records')) {
            throw new RuntimeException('Synthetic income failure');
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM rental_properties')) {
            return $this->pdo->propertyExists ? ['id' => '7', 'property_type' => 'house'] : false;
        }
        if (str_contains($this->sql, 'FROM rental_tenants')) {
            return $this->pdo->tenantExists ? ['id' => '3'] : false;
        }
        if (str_contains($this->sql, 'FROM rental_leases')) {
            if (str_contains($this->sql, 'id = :id')) {
                return $this->pdo->leaseExists ? ['id' => '8'] : false;
            }
            return $this->pdo->activeLeaseOverlap ? ['id' => '8'] : false;
        }
        if (str_contains($this->sql, 'FROM rental_vacancies')) {
            return $this->pdo->vacancyOverlap ? ['id' => '8'] : false;
        }
        if (str_contains($this->sql, 'FROM rental_deposits')) {
            return ['id' => '5', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '8', 'amount' => '1000', 'notes' => null];
        }
        if (str_contains($this->sql, 'FROM transactions')) {
            if ($this->pdo->depositTransaction) {
                return ['id' => '22', 'transaction_type' => 'rental_deposit_receipt', 'status' => 'posted', 'amount' => '1000', 'date' => '2026-03-10'];
            }
            if ($this->pdo->incomeTransaction) {
                return ['id' => '22', 'transaction_type' => 'income', 'status' => 'posted', 'amount' => '100', 'date' => '2026-03-10'];
            }
            return ['id' => '99', 'transaction_type' => 'expense', 'status' => 'posted', 'amount' => '999', 'date' => '2026-04-04'];
        }
        if (str_contains($this->sql, 'FROM income_records')) {
            return ['id' => '21', 'income_type' => 'other', 'amount' => '100', 'received_date' => '2026-03-10',
                'transaction_id' => $this->pdo->incomeTransaction ? '22' : '23'];
        }
        if (str_contains($this->sql, 'FROM rental_charges')) {
            if (!$this->pdo->chargeExists) {
                return false;
            }
            return ['id' => '9', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '8',
                'due_date' => '2026-03-01', 'amount_due' => '1000'];
        }
        if (str_contains($this->sql, 'LAST_INSERT_ID()')) {
            return ['id' => (string) ++$this->pdo->lastId];
        }
        return false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM rental_rent_payments')) {
            return $this->pdo->payments;
        }
        return str_contains($this->sql, 'FROM rental_deposit_movements') ? $this->pdo->depositMovements : [];
    }
}
