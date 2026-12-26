<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\RentalBillSettlement;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class RentalBillSettlementTest extends TestCase
{
    public function testLinkedBillSettlementUsesOneExistingExpenseMovement(): void
    {
        $pdo = new RentalBillSettlementPdo();
        RentalBillSettlement::sync(new Database($pdo), '42', '9', '1000', '2026-04-04', '33');

        self::assertCount(5, $pdo->executed);
        self::assertStringContainsString('owner_id = :owner_id AND bill_id = :bill_id', $pdo->executed[0]['sql']);
        self::assertStringStartsWith('INSERT INTO rental_movements', $pdo->executed[2]['sql']);
        self::assertSame('33', $pdo->executed[2]['parameters'][':transaction_id']);
        self::assertStringStartsWith('UPDATE rental_costs', $pdo->executed[4]['sql']);
        self::assertSame('33', $pdo->executed[4]['parameters'][':transaction_id']);
        self::assertSame('44', $pdo->executed[4]['parameters'][':movement_id']);
    }

    public function testUnlinkedBillHasNoRentalWrites(): void
    {
        $pdo = new RentalBillSettlementPdo();
        $pdo->linked = false;
        RentalBillSettlement::sync(new Database($pdo), '42', '9', '1000', '2026-04-04', '33');
        self::assertCount(1, $pdo->executed);
    }

    public function testChangedSettlementUpdatesTheCostAmount(): void
    {
        $pdo = new RentalBillSettlementPdo();
        RentalBillSettlement::sync(new Database($pdo), '42', '9', '900', '2026-04-04', '33');
        self::assertSame('900', $pdo->executed[2]['parameters'][':amount']);
        self::assertSame('900', $pdo->executed[4]['parameters'][':amount']);
    }

    public function testSettlementBelowAllocationsIsRejectedBeforeRentalWrites(): void
    {
        $pdo = new RentalBillSettlementPdo();
        $pdo->allocations = [['amount' => '600'], ['amount' => '400']];
        try {
            RentalBillSettlement::sync(new Database($pdo), '42', '9', '900', '2026-04-04', '33');
            self::fail('Settlement below the allocations must not be linked.');
        } catch (BillConflictException $exception) {
            self::assertSame('actual_amount', $exception->field);
        }
        self::assertCount(2, $pdo->executed);
    }
}

final class RentalBillSettlementPdo extends PDO
{
    public bool $linked = true;
    public array $allocations = [];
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
        return new RentalBillSettlementStatement($this, $query);
    }

    public function inTransaction(): bool
    {
        return true;
    }
}

final class RentalBillSettlementStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private RentalBillSettlementPdo $pdo, private string $sql)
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
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM rental_costs')) {
            return $this->pdo->linked ? ['id' => '5', 'property_id' => '7', 'amount' => '1000', 'paid_date' => null] : false;
        }
        return str_contains($this->sql, 'LAST_INSERT_ID()') ? ['id' => '44'] : false;
    }

    public function rowCount(): int
    {
        return 1;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return str_contains($this->sql, 'FROM rental_cost_allocations') ? $this->pdo->allocations : [];
    }
}
