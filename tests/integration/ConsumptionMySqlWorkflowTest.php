<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ConsumptionReportService;
use FinTrack\Persistence\ConsumptionRepository;
use FinTrack\Persistence\Database;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\ConsumptionMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class ConsumptionMySqlWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    private ?Database $database = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_CONSUMPTION_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_CONSUMPTION_T019_APPROVED') !== '1') {
            self::markTestSkipped('T019 consumption integration requires separate approval.');
        }
        $this->pdo = ConsumptionMySqlTarget::connect();
        ConsumptionMySqlTarget::assertEmpty($this->pdo);
        $this->database = new Database($this->pdo);
    }

    public function testLinkedBillAndTransactionSingleCountingOwnerIsolation(): void
    {
        $owner = $this->createOwner();
        $other = $this->createOwner();
        $database = $this->database;
        self::assertNotNull($database);
        $database->execute(
            "INSERT INTO accounts (owner_id, name, account_type, opening_balance, opening_date) "
            . "VALUES (:owner, 'Synthetic', 'bank', '1000', '2026-04-01')",
            ['owner' => $owner]
        );
        $account = (string) $this->pdo->lastInsertId();
        $database->execute(
            "INSERT INTO transactions (owner_id, transaction_type, status, amount, `date`, category, account_id) "
            . "VALUES (:owner, 'expense', 'posted', '100', '2026-04-10', 'electricity', :account)",
            ['owner' => $owner, 'account' => $account]
        );
        $transaction = (string) $this->pdo->lastInsertId();
        $database->execute(
            "INSERT INTO bills (owner_id, series_id, name, category, recurrence, status, due_date, paid_date, "
            . "actual_amount, transaction_id) VALUES (:owner, NULL, 'Synthetic bill', 'internet', 'one_time', "
            . "'paid', '2026-04-15', '2026-04-15', '75', :transaction)",
            ['owner' => $owner, 'transaction' => $transaction]
        );
        $bill = (string) $this->pdo->lastInsertId();
        $repository = new ConsumptionRepository($database);
        $record = $repository->create($owner, [
            'category' => 'electricity',
            'date' => '2026-04-10',
            'period' => '2026-04',
            'amount' => '100',
            'quantity' => '125',
            'unit' => 'kWh',
            'transaction_id' => $transaction,
            'bill_id' => null,
            'source_name' => 'Synthetic',
            'notes' => null,
        ]);
        self::assertSame($owner, $record->ownerId);
        try {
            $repository->create($other, [
                'category' => 'internet',
                'date' => '2026-04-15',
                'period' => '2026-04',
                'amount' => '75',
                'quantity' => null,
                'unit' => null,
                'transaction_id' => null,
                'bill_id' => $bill,
                'source_name' => null,
                'notes' => null,
            ]);
            self::fail('A foreign bill settlement was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $billRecord = $repository->create($owner, [
            'category' => 'internet',
            'date' => '2026-04-15',
            'period' => '2026-04',
            'amount' => '75',
            'quantity' => null,
            'unit' => null,
            'transaction_id' => null,
            'bill_id' => $bill,
            'source_name' => null,
            'notes' => null,
        ]);
        self::assertNotNull($billRecord);
        try {
            $repository->update($other, $record->id, [
                'category' => 'electricity',
                'date' => '2026-04-11',
                'period' => '2026-04',
                'amount' => '999',
                'quantity' => null,
                'unit' => null,
                'transaction_id' => null,
                'bill_id' => null,
                'source_name' => null,
                'notes' => null,
            ]);
            self::fail('A foreign consumption record was changed.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $report = (new ConsumptionReportService($repository))->report(
            $owner,
            '2026-04-01',
            '2026-04-30'
        );
        self::assertSame('100', $report['totals'][0]['amount']);
        self::assertSame('75', $report['totals'][3]['amount']);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->database !== null) {
                foreach (array_reverse($this->owners) as $owner) {
                    $this->database->execute('DELETE FROM consumption_records WHERE owner_id = :owner', ['owner' => $owner]);
                    $this->database->execute('DELETE FROM bills WHERE owner_id = :owner', ['owner' => $owner]);
                    $this->database->execute('DELETE FROM transactions WHERE owner_id = :owner', ['owner' => $owner]);
                    $this->database->execute('DELETE FROM accounts WHERE owner_id = :owner', ['owner' => $owner]);
                    $this->database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
                }
            }
        } finally {
            $this->database = null;
            $this->pdo = null;
            if (getenv('FINTRACK_CONSUMPTION_MYSQL_INTEGRATION') === '1'
                && getenv('FINTRACK_CONSUMPTION_T019_APPROVED') === '1') {
                ConsumptionMySqlTarget::assertEmpty(ConsumptionMySqlTarget::connect());
            }
            parent::tearDown();
        }
    }

    private function createOwner(): string
    {
        $database = $this->database;
        self::assertNotNull($database);
        $database->execute(
            "INSERT INTO users (email, status, created_at) VALUES (:email, 'active', '2026-01-01 00:00:00')",
            ['email' => 'synthetic-' . bin2hex(random_bytes(8)) . '@example.test']
        );
        $id = (string) $this->pdo->lastInsertId();
        $this->owners[] = $id;
        return $id;
    }
}
