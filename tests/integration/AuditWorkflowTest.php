<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\Database;
use FinTrack\Tests\Support\AuditMySqlTarget;
use FinTrack\Tests\Support\FailingContributionAuditPdo;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AuditWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_AUDIT_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_AUDIT_T015_APPROVED') !== '1') {
            self::markTestSkipped('Audit integration requires separate T015 approval and opt-in.');
        }
        $pdo = AuditMySqlTarget::connect();
        AuditMySqlTarget::assertEmpty($pdo);
        $this->pdo = $pdo;
    }

    public function testContributionCorrectionCommitsMinimalAuditAndCreatedExpense(): void
    {
        [$database, $corrections, $owner, $record] = $this->createFixture();
        $before = $this->financial($record, '100', '2026-05-01');
        $corrections->correct($owner, $record->id, $this->correction('150', '2026-05-02'));
        $contribution = $this->record($database, $owner, $record->id);
        $movement = $this->movement($database, $owner, $record->transactionId);
        self::assertNotNull($contribution);
        self::assertSame('150', (string) $contribution['amount']);
        self::assertSame('2026-05-02', $contribution['date']);
        self::assertSame($record->transactionId, (string) $contribution['transaction_id']);
        self::assertNotNull($movement);
        self::assertSame('150', (string) $movement['amount']);
        self::assertSame('2026-05-02', $movement['date']);
        self::assertSame('posted', $movement['status']);
        $this->assertAudit($database, $owner, $record->id, 'corrected', $before, $this->financial($record, '150', '2026-05-02'));
    }

    public function testContributionDeletionCommitsMinimalAuditAndVoidsCreatedExpense(): void
    {
        [$database, $corrections, $owner, $record] = $this->createFixture();
        $corrections->delete($owner, $record->id);
        self::assertNull($this->record($database, $owner, $record->id));
        $movement = $this->movement($database, $owner, $record->transactionId);
        self::assertNotNull($movement);
        self::assertSame('void', $movement['status']);
        self::assertSame('100', (string) $movement['amount']);
        self::assertSame('2026-05-01', $movement['date']);
        $this->assertAudit($database, $owner, $record->id, 'deleted', $this->financial($record, '100', '2026-05-01'), null);
    }

    public function testContributionCorrectionAuditFailureRollsBackMovementAndHistory(): void
    {
        $this->assertAuditFailureRollsBack(false);
    }

    public function testContributionDeletionAuditFailureRollsBackVoidAndHistory(): void
    {
        $this->assertAuditFailureRollsBack(true);
    }

    public function testLinkedContributionCorrectionAndDeletionPreserveIndependentExpense(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created)',
            ['email' => 'linked-audit-owner@example.test', 'status' => 'active', 'created' => '2026-01-01 00:00:00']
        );
        $owner = (string) $this->pdo->lastInsertId();
        $this->owners[] = $owner;
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) '
            . 'VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '100', 'date' => '2026-05-01', 'category' => 'Synthetic']
        );
        $transactionId = (string) $this->pdo->lastInsertId();
        $repository = new ContributionRepository($database);
        $record = (new ContributionService($repository))->create($owner, [
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-05-01', 'transaction_id' => $transactionId,
        ]);
        $movement = $this->movement($database, $owner, $transactionId);
        self::assertNotNull($movement);
        $before = [
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-05-01', 'account_id' => null,
            'transaction_id' => $transactionId, 'movement_origin' => 'linked',
        ];
        $after = $before;
        $after['category'] = 'infaq';
        $corrections = new RecordCorrectionService($repository);
        $corrections->correct($owner, $record->id, ['category' => 'infaq', 'amount' => '100', 'date' => '2026-05-01']);
        self::assertSame($movement, $this->movement($database, $owner, $transactionId));
        $this->assertAudit($database, $owner, $record->id, 'corrected', $before, $after);
        $corrections->delete($owner, $record->id);
        self::assertNull($this->record($database, $owner, $record->id));
        self::assertSame($movement, $this->movement($database, $owner, $transactionId));
        $audit = $database->fetchAll('SELECT * FROM contribution_audit ORDER BY id');
        self::assertCount(2, $audit);
        self::assertSame($owner, (string) $audit[1]['owner_id']);
        self::assertSame($record->id, (string) $audit[1]['contribution_id']);
        self::assertSame('deleted', $audit[1]['action']);
        self::assertEquals($after, json_decode($audit[1]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        self::assertNull($audit[1]['after_financial']);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pdo !== null) {
                $database = new Database($this->pdo);
                foreach ($this->owners as $owner) {
                    foreach (['contribution_audit', 'contributions', 'transactions'] as $table) {
                        $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $owner]);
                    }
                    $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
                }
            }
        } finally {
            try {
                if ($this->pdo !== null) {
                    AuditMySqlTarget::assertEmpty(AuditMySqlTarget::connect());
                }
            } finally {
                parent::tearDown();
            }
        }
    }

    /** @return array{Database, RecordCorrectionService, string, Contribution} */
    private function createFixture(): array
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created)',
            ['email' => 'audit-owner@example.test', 'status' => 'active', 'created' => '2026-01-01 00:00:00']
        );
        $owner = (string) $this->pdo->lastInsertId();
        $this->owners[] = $owner;
        $repository = new ContributionRepository($database);
        $record = (new ContributionService($repository))->create($owner, [
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-05-01', 'unallocated' => true,
            'recipient' => 'Synthetic recipient', 'notes' => 'Synthetic private note',
        ]);
        return [$database, new RecordCorrectionService($repository), $owner, $record];
    }

    private function assertAuditFailureRollsBack(bool $deletion): void
    {
        [$database, $corrections, $owner, $record] = $this->createFixture();
        $corrections->correct($owner, $record->id, $this->correction('120', '2026-05-02'));
        $beforeRecord = $this->record($database, $owner, $record->id);
        $beforeMovement = $this->movement($database, $owner, $record->transactionId);
        $audit = $database->fetchAll('SELECT * FROM contribution_audit ORDER BY id');
        self::assertNotNull($beforeRecord);
        self::assertNotNull($beforeMovement);
        self::assertCount(1, $audit);
        self::assertNotNull($this->pdo);
        $fault = new FailingContributionAuditPdo(
            $this->pdo,
            $owner,
            $record->transactionId,
            $deletion ? '120' : '150',
            $deletion ? 'void' : 'posted'
        );
        $failing = new RecordCorrectionService(new ContributionRepository(new Database($fault)));
        try {
            if ($deletion) {
                $failing->delete($owner, $record->id);
            } else {
                $failing->correct($owner, $record->id, $this->correction('150', '2026-05-03'));
            }
            self::fail('The audit failure must abort the mutation.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic contribution audit failure.', $exception->getMessage());
        }
        self::assertTrue($fault->observedUncommittedMovement);
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($beforeRecord, $this->record($database, $owner, $record->id));
        self::assertSame($beforeMovement, $this->movement($database, $owner, $record->transactionId));
        self::assertSame($audit, $database->fetchAll('SELECT * FROM contribution_audit ORDER BY id'));
    }

    /** @return array<string, string> */
    private function correction(string $amount, string $date): array
    {
        return ['category' => 'zakat', 'amount' => $amount, 'date' => $date, 'recipient' => 'Synthetic recipient', 'notes' => 'Synthetic private note'];
    }

    /** @return array<string, string|null> */
    private function financial(Contribution $record, string $amount, string $date): array
    {
        return [
            'category' => 'zakat', 'amount' => $amount, 'date' => $date,
            'account_id' => null, 'transaction_id' => $record->transactionId, 'movement_origin' => 'created',
        ];
    }

    /** @param array<string, string|null> $before
     *  @param array<string, string|null>|null $after
     */
    private function assertAudit(Database $database, string $owner, string $id, string $action, array $before, ?array $after): void
    {
        $audit = $database->fetchAll(
            'SELECT owner_id, contribution_id, action, before_financial, after_financial FROM contribution_audit ORDER BY id'
        );
        self::assertCount(1, $audit);
        self::assertSame($owner, (string) $audit[0]['owner_id']);
        self::assertSame($id, (string) $audit[0]['contribution_id']);
        self::assertSame($action, $audit[0]['action']);
        self::assertEquals($before, json_decode($audit[0]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        if ($after === null) {
            self::assertNull($audit[0]['after_financial']);
        } else {
            self::assertEquals($after, json_decode($audit[0]['after_financial'], true, flags: JSON_THROW_ON_ERROR));
        }
    }

    /** @return array<string, mixed>|null */
    private function record(Database $database, string $owner, string $id): ?array
    {
        return $database->fetchOne('SELECT * FROM contributions WHERE owner_id = :owner AND id = :id', ['owner' => $owner, 'id' => $id]);
    }

    /** @return array<string, mixed>|null */
    private function movement(Database $database, string $owner, string $id): ?array
    {
        return $database->fetchOne('SELECT * FROM transactions WHERE owner_id = :owner AND id = :id', ['owner' => $owner, 'id' => $id]);
    }
}
