<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\ContributionMySqlTarget;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContributionWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_CONTRIBUTION_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_CONTRIBUTION_T014_APPROVED') !== '1') {
            self::markTestSkipped('Contribution integration requires separate T014 approval and opt-in.');
        }
        $pdo = ContributionMySqlTarget::connect();
        ContributionMySqlTarget::assertEmpty($pdo);
        $this->pdo = $pdo;
    }

    public function testCreatedAndLinkedExpensesCorrectionDeletionAndReportIsolation(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'giving-owner@example.test');
        $other = $this->owner($database, 'giving-other@example.test');
        $repository = new ContributionRepository($database);
        $service = new ContributionService($repository);
        $corrections = new RecordCorrectionService($repository);
        $reports = new ReportService(new ReportRepository($database));
        $record = $service->create($owner, [
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-05-01', 'unallocated' => true,
            'recipient' => 'Synthetic recipient', 'notes' => 'Synthetic private note',
        ]);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('100', $report['metrics']['contributions']['amount']);
        self::assertSame('100', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-100', $report['metrics']['net_cash_flow']['amount']);
        $database->execute(
            'INSERT INTO goals (owner_id, name, target_amount, target_date, status) VALUES (:owner, :name, :amount, :date, :status)',
            ['owner' => $owner, 'name' => 'Synthetic goal', 'amount' => '1000', 'date' => '2027-01-01', 'status' => 'active']
        );
        $goal = (string) $this->pdo->lastInsertId();
        $database->execute(
            'INSERT INTO goal_progress_entries (owner_id, goal_id, date, amount, transaction_id) VALUES (:owner, :goal, :date, :amount, :transaction)',
            ['owner' => $owner, 'goal' => $goal, 'date' => '2026-05-01', 'amount' => '100', 'transaction' => $record->transactionId]
        );
        foreach ([
            fn () => $corrections->correct($owner, $record->id, ['category' => 'zakat', 'amount' => '150', 'date' => '2026-05-02']),
            fn () => $corrections->delete($owner, $record->id),
        ] as $shared) {
            try {
                $shared();
                self::fail('A shared movement must not be changed or voided.');
            } catch (HttpException $exception) {
                self::assertSame(409, $exception->statusCode());
            }
        }
        $database->execute('DELETE FROM goal_progress_entries WHERE owner_id = :owner AND goal_id = :goal', ['owner' => $owner, 'goal' => $goal]);
        $database->execute('DELETE FROM goals WHERE owner_id = :owner AND id = :goal', ['owner' => $owner, 'goal' => $goal]);
        $result = $corrections->correct($owner, $record->id, ['category' => 'zakat', 'amount' => '150', 'date' => '2026-05-02']);
        self::assertSame('50', $result['expense_change']);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('150', $report['metrics']['contributions']['amount']);
        self::assertSame('150', $report['metrics']['actual_spending']['amount']);
        try {
            $corrections->delete($other, $record->id);
            self::fail('A foreign owner must not delete the contribution.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $corrections->delete($owner, $record->id);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('0', $report['metrics']['contributions']['amount']);
        self::assertSame('0', $report['metrics']['actual_spending']['amount']);
        $audit = $database->fetchAll('SELECT action, before_financial, after_financial FROM contribution_audit WHERE owner_id = :owner ORDER BY id', ['owner' => $owner]);
        self::assertCount(2, $audit);
        self::assertStringNotContainsString('Synthetic private note', json_encode($audit, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Synthetic recipient', json_encode($audit, JSON_THROW_ON_ERROR));

        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '200', 'date' => '2026-05-03', 'category' => 'Synthetic']
        );
        $transactionId = (string) $this->pdo->lastInsertId();
        $linked = $service->create($owner, ['category' => 'infaq', 'amount' => '200', 'date' => '2026-05-03', 'transaction_id' => $transactionId]);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('200', $report['metrics']['contributions']['amount']);
        self::assertSame('200', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-200', $report['metrics']['net_cash_flow']['amount']);
        $otherReport = $reports->buildReport($other, ['period' => '2026-05']);
        self::assertSame('0', $otherReport['metrics']['contributions']['amount']);
        self::assertSame('0', $otherReport['metrics']['actual_spending']['amount']);
        try {
            $service->create($other, ['category' => 'infaq', 'amount' => '200', 'date' => '2026-05-03', 'transaction_id' => $transactionId]);
            self::fail('Another owner must not link the transaction.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        foreach ([
            fn () => $service->create($owner, ['category' => 'waqf', 'amount' => '200', 'date' => '2026-05-03', 'transaction_id' => $transactionId]),
            fn () => $corrections->correct($owner, $linked->id, ['category' => 'infaq', 'amount' => '201', 'date' => '2026-05-03']),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('The conflicting transaction operation must be rejected.');
            } catch (HttpException $exception) {
                self::assertSame(409, $exception->statusCode());
            }
        }
        $result = $corrections->delete($owner, $linked->id);
        self::assertSame('0', $result['expense_change']);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('0', $report['metrics']['contributions']['amount']);
        self::assertSame('200', $report['metrics']['actual_spending']['amount']);
    }

    public function testGoalProgressCorrectionsPreserveTheLedgerAndAuditHistory(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'progress-owner@example.test');
        $other = $this->owner($database, 'progress-other@example.test');
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '100', 'date' => '2026-05-01', 'category' => 'Synthetic']
        );
        $transactionId = (string) $this->pdo->lastInsertId();
        $beforeTransaction = $database->fetchOne('SELECT * FROM transactions WHERE owner_id = :owner AND id = :id', ['owner' => $owner, 'id' => $transactionId]);
        $goals = new GoalService(new GoalRepository($database));
        $goal = $goals->create($owner, ['name' => 'Synthetic goal', 'target_amount' => '500', 'target_date' => '2027-01-01']);
        $entry = $goals->addEntry($owner, $goal->id, ['date' => '2026-05-01', 'amount' => '100', 'transaction_id' => $transactionId]);
        $result = $goals->correctEntry($owner, $entry->id, ['date' => '2026-05-02', 'amount' => '150']);
        self::assertSame('50', $result['progress_change']);
        self::assertSame('150', $goals->findAll($owner)[0]->progress());
        try {
            $goals->deleteEntry($other, $entry->id, []);
            self::fail('A foreign owner must not delete the entry.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame('-150', $goals->deleteEntry($owner, $entry->id, [])['progress_change']);
        self::assertSame('0', $goals->findAll($owner)[0]->progress());
        self::assertSame($beforeTransaction, $database->fetchOne(
            'SELECT * FROM transactions WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $transactionId]
        ));
        $audit = $database->fetchAll('SELECT action, before_financial, after_financial FROM goal_progress_audit WHERE owner_id = :owner ORDER BY id', ['owner' => $owner]);
        self::assertCount(2, $audit);
        self::assertSame(['corrected', 'deleted'], array_column($audit, 'action'));
        $before = [
            'id' => $entry->id, 'goal_id' => $goal->id, 'date' => '2026-05-01',
            'amount' => '100', 'transaction_id' => $transactionId,
        ];
        $after = [
            'id' => $entry->id, 'goal_id' => $goal->id, 'date' => '2026-05-02',
            'amount' => '150', 'transaction_id' => $transactionId,
        ];
        self::assertEquals($before, json_decode($audit[0]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertEquals($after, json_decode($audit[0]['after_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertEquals($after, json_decode($audit[1]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertNull($audit[1]['after_financial']);
    }

    public function testContributionPersistsTheSelectedSameOwnerAccount(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'allocated-owner@example.test');
        $account = $this->account($database, $owner);
        $service = new ContributionService(new ContributionRepository($database));
        $record = $service->create($owner, [
            'category' => 'zakat', 'amount' => '125', 'date' => '2026-05-01', 'account_id' => $account,
        ]);
        self::assertSame($account, $record->accountId);
        $contribution = $database->fetchOne(
            'SELECT owner_id, account_id, transaction_id FROM contributions WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $record->id]
        );
        self::assertNotNull($contribution);
        self::assertSame($owner, (string) $contribution['owner_id']);
        self::assertSame($account, (string) $contribution['account_id']);
        self::assertSame($record->transactionId, (string) $contribution['transaction_id']);
        $movement = $database->fetchOne(
            'SELECT owner_id, account_id, amount, status FROM transactions WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $record->transactionId]
        );
        self::assertNotNull($movement);
        self::assertSame($owner, (string) $movement['owner_id']);
        self::assertSame($account, (string) $movement['account_id']);
        self::assertSame('125', (string) $movement['amount']);
        self::assertSame('posted', $movement['status']);
    }

    public function testContributionAccountForeignKeyRejectsAnotherOwnersAccount(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'foreign-account-owner@example.test');
        $other = $this->owner($database, 'foreign-account-other@example.test');
        $foreignAccount = $this->account($database, $other);
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '125', 'date' => '2026-05-01', 'category' => 'Synthetic']
        );
        $transaction = (string) $this->pdo->lastInsertId();
        try {
            $database->execute(
                'INSERT INTO contributions (owner_id, category, amount, date, account_id, transaction_id, movement_origin) '
                . 'VALUES (:owner, :category, :amount, :date, :account, :transaction, :origin)',
                [
                    'owner' => $owner, 'category' => 'zakat', 'amount' => '125', 'date' => '2026-05-01',
                    'account' => $foreignAccount, 'transaction' => $transaction, 'origin' => 'linked',
                ]
            );
            self::fail('The database must reject a foreign owner account.');
        } catch (PDOException $exception) {
            self::assertSame('23000', (string) $exception->getCode());
            self::assertSame(1452, (int) ($exception->errorInfo[1] ?? 0));
            self::assertStringContainsString('fk_contributions_account', $exception->getMessage());
        }
        $row = $database->fetchOne('SELECT COUNT(*) AS n FROM contributions WHERE owner_id = :owner', ['owner' => $owner]);
        self::assertNotNull($row);
        self::assertSame('0', (string) $row['n']);
    }

    public function testGoalProgressAuditFailureRollsBackWithoutChangingTheLedger(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'audit-rollback-owner@example.test');
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '100', 'date' => '2026-05-01', 'category' => 'Synthetic']
        );
        $transaction = (string) $this->pdo->lastInsertId();
        $goals = new GoalService(new GoalRepository($database));
        $goal = $goals->create($owner, ['name' => 'Synthetic goal', 'target_amount' => '500', 'target_date' => '2027-01-01']);
        $entry = $goals->addEntry($owner, $goal->id, ['date' => '2026-05-01', 'amount' => '100', 'transaction_id' => $transaction]);
        $entryQuery = 'SELECT * FROM goal_progress_entries WHERE owner_id = :owner AND id = :id';
        $transactionQuery = 'SELECT * FROM transactions WHERE owner_id = :owner AND id = :id';
        $beforeEntry = $database->fetchOne($entryQuery, ['owner' => $owner, 'id' => $entry->id]);
        $beforeTransaction = $database->fetchOne($transactionQuery, ['owner' => $owner, 'id' => $transaction]);
        self::assertNotNull($beforeEntry);
        self::assertNotNull($beforeTransaction);
        $fault = new FailingGoalAuditPdo($this->pdo);
        $failingGoals = new GoalService(new GoalRepository(new Database($fault)));
        try {
            $failingGoals->correctEntry($owner, $entry->id, ['date' => '2026-05-02', 'amount' => '150']);
            self::fail('The injected audit failure must abort the correction.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic goal audit failure.', $exception->getMessage());
        }
        self::assertTrue($fault->updatePrepared);
        self::assertTrue($fault->auditFailed);
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($beforeEntry, $database->fetchOne($entryQuery, ['owner' => $owner, 'id' => $entry->id]));
        self::assertSame($beforeTransaction, $database->fetchOne($transactionQuery, ['owner' => $owner, 'id' => $transaction]));
        $audit = $database->fetchOne('SELECT COUNT(*) AS n FROM goal_progress_audit WHERE owner_id = :owner', ['owner' => $owner]);
        self::assertNotNull($audit);
        self::assertSame('0', (string) $audit['n']);
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            $database = new Database($this->pdo);
            foreach ($this->owners as $owner) {
                foreach (['goal_progress_audit', 'goal_progress_entries', 'goals', 'contribution_audit', 'contributions', 'report_periods', 'transactions', 'accounts'] as $table) {
                    $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $owner]);
                }
                $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
            }
            ContributionMySqlTarget::assertEmpty($this->pdo);
        }
        parent::tearDown();
    }

    private function owner(Database $database, string $email): string
    {
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created)',
            ['email' => $email, 'status' => 'active', 'created' => '2026-01-01 00:00:00']
        );
        self::assertNotNull($this->pdo);
        $id = (string) $this->pdo->lastInsertId();
        $this->owners[] = $id;
        return $id;
    }

    private function account(Database $database, string $owner): string
    {
        self::assertNotNull($this->pdo);
        $database->execute(
            'INSERT INTO accounts (owner_id, name, account_type, opening_balance, opening_date, status) '
            . 'VALUES (:owner, :name, :type, :balance, :date, :status)',
            ['owner' => $owner, 'name' => 'Synthetic account', 'type' => 'cash', 'balance' => '0', 'date' => '2026-01-01', 'status' => 'active']
        );
        return (string) $this->pdo->lastInsertId();
    }
}

final class FailingGoalAuditPdo extends PDO
{
    public bool $updatePrepared = false;
    public bool $auditFailed = false;

    public function __construct(private readonly PDO $guarded)
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->guarded->setAttribute($attribute, $value);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'UPDATE goal_progress_entries SET')) {
            $this->updatePrepared = true;
        }
        if (str_starts_with($query, 'INSERT INTO goal_progress_audit')) {
            $this->auditFailed = true;
            throw new RuntimeException('Synthetic goal audit failure.');
        }
        return $this->guarded->prepare($query, $options);
    }

    public function inTransaction(): bool
    {
        return $this->guarded->inTransaction();
    }

    public function beginTransaction(): bool
    {
        return $this->guarded->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->guarded->commit();
    }

    public function rollBack(): bool
    {
        return $this->guarded->rollBack();
    }
}
