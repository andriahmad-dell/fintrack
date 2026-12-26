<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\GoalService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\FailingGoalCorrectionAuditPdo;
use FinTrack\Tests\Support\GoalMySqlTarget;
use FinTrack\Tests\Support\PausingGoalArchivePdo;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GoalWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_GOAL_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_GOAL_T013_APPROVED') !== '1') {
            self::markTestSkipped('Goal integration requires separate T013 approval and opt-in.');
        }
        $pdo = GoalMySqlTarget::connect();
        GoalMySqlTarget::assertEmpty($pdo);
        $this->pdo = $pdo;
    }

    public function testProgressArchiveIsolationAndInformationalTransactionLinks(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->createOwner($database, 'goal-owner@example.test');
        $other = $this->createOwner($database, 'goal-other@example.test');
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) '
            . 'VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '300', 'date' => '2026-01-01', 'category' => 'Synthetic']
        );
        $transaction = (string) $this->pdo->lastInsertId();
        $before = $database->fetchAll('SELECT * FROM transactions ORDER BY id');
        $service = new GoalService(new GoalRepository($database));
        $goal = $service->create($owner, ['name' => 'Synthetic goal', 'target_amount' => '500', 'target_date' => '2027-01-01']);
        $otherGoal = $service->create($owner, ['name' => 'Second goal', 'target_amount' => '100', 'target_date' => '2027-01-01']);
        $service->addEntry($owner, $goal->id, ['date' => '2026-01-01', 'amount' => '200', 'transaction_id' => $transaction]);
        $service->addEntry($owner, $goal->id, ['date' => '2026-02-01', 'amount' => '400', 'transaction_id' => $transaction]);
        $service->addEntry($owner, $otherGoal->id, ['date' => '2026-02-02', 'amount' => '1', 'transaction_id' => $transaction]);
        $archived = $service->archive($owner, $goal->id, []);
        self::assertSame('600', $archived->progress());
        self::assertSame('0', $archived->remaining());
        foreach ([
            fn () => $service->update($owner, $goal->id, ['name' => 'Archived goal', 'target_amount' => '800', 'target_date' => '2028-01-01']),
            fn () => $service->addEntry($owner, $goal->id, ['date' => '2026-03-01', 'amount' => '50']),
        ] as $change) {
            try {
                $change();
                self::fail('An archived goal cannot be edited or receive new progress.');
            } catch (HttpException $exception) {
                self::assertSame(409, $exception->statusCode());
            }
        }
        $goals = $service->findAll($owner);
        self::assertSame('archived', $goals[0]->status);
        self::assertSame('600', $goals[0]->progress());
        self::assertSame('0', $goals[0]->remaining());
        self::assertCount(2, $goals[0]->entries);
        self::assertSame([], $service->findAll($other));
        foreach ([
            fn () => $service->archive($other, $goal->id, []),
            fn () => $service->addEntry($other, $goal->id, ['date' => '2026-01-01', 'amount' => '1']),
            fn () => $service->addEntry($other, $service->create($other, ['name' => 'Foreign goal', 'target_amount' => '1', 'target_date' => '2027-01-01'])->id, [
                'date' => '2026-01-01', 'amount' => '1', 'transaction_id' => $transaction,
            ]),
        ] as $forbidden) {
            try {
                $forbidden();
                self::fail('A foreign record must not be accessible.');
            } catch (HttpException $exception) {
                self::assertSame(404, $exception->statusCode());
            }
        }
        self::assertSame($before, $database->fetchAll('SELECT * FROM transactions ORDER BY id'));
        self::assertSame('3', (string) $database->fetchOne('SELECT COUNT(*) AS n FROM goal_progress_entries')['n']);
    }

    public function testGoalArchiveCommitsStateAndOwnerScopedAuditWithoutChangingHistory(): void
    {
        [$database, $service, $owner, $goalId] = $this->createArchiveFixture();
        $entries = $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id');
        $transactions = $database->fetchAll('SELECT * FROM transactions ORDER BY id');

        $service->archive($owner, $goalId, []);

        $goal = $database->fetchOne(
            'SELECT * FROM goals WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $goalId]
        );
        self::assertNotNull($goal);
        self::assertSame('archived', $goal['status']);
        self::assertSame($entries, $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id'));
        self::assertSame($transactions, $database->fetchAll('SELECT * FROM transactions ORDER BY id'));
        $audit = $database->fetchAll(
            'SELECT owner_id, record_type, record_id, action, before_financial, after_financial '
            . 'FROM record_change_audit ORDER BY id'
        );
        self::assertCount(1, $audit);
        self::assertSame($owner, (string) $audit[0]['owner_id']);
        self::assertSame('goal', $audit[0]['record_type']);
        self::assertSame($goalId, (string) $audit[0]['record_id']);
        self::assertSame('archived', $audit[0]['action']);
        $financial = ['target_amount' => '500', 'target_date' => '2027-01-01', 'status' => 'active', 'progress' => '200'];
        self::assertEquals($financial, json_decode($audit[0]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
        $financial['status'] = 'archived';
        self::assertEquals($financial, json_decode($audit[0]['after_financial'], true, flags: JSON_THROW_ON_ERROR));
    }

    public function testGoalArchiveAuditFailureRollsBackStateAndPreservesHistory(): void
    {
        [$database, $service, $owner, $goalId] = $this->createArchiveFixture();
        $service->update($owner, $goalId, [
            'name' => 'Synthetic goal', 'target_amount' => '600', 'target_date' => '2027-01-01',
        ]);
        $goalParameters = ['owner' => $owner, 'id' => $goalId];
        $goalSql = 'SELECT * FROM goals WHERE owner_id = :owner AND id = :id';
        $beforeGoal = $database->fetchOne($goalSql, $goalParameters);
        self::assertNotNull($beforeGoal);
        self::assertSame('active', $beforeGoal['status']);
        $entries = $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id');
        $transactions = $database->fetchAll('SELECT * FROM transactions ORDER BY id');
        $audit = $database->fetchAll('SELECT * FROM record_change_audit ORDER BY id');
        self::assertCount(1, $audit);
        self::assertNotNull($this->pdo);
        $fault = new FailingGoalArchiveAuditPdo($this->pdo, $owner, $goalId);
        $failingService = new GoalService(new GoalRepository(new Database($fault)));

        try {
            $failingService->archive($owner, $goalId, []);
            self::fail('The audit failure must abort goal archival.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic goal archive audit failure.', $exception->getMessage());
        }

        self::assertTrue($fault->observedUncommittedArchive);
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($beforeGoal, $database->fetchOne($goalSql, $goalParameters));
        self::assertSame($entries, $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id'));
        self::assertSame($transactions, $database->fetchAll('SELECT * FROM transactions ORDER BY id'));
        self::assertSame($audit, $database->fetchAll('SELECT * FROM record_change_audit ORDER BY id'));
    }

    public function testGoalCorrectionCommitsStateAndMinimalOwnerScopedAudit(): void
    {
        [$database, $service, $owner, $goalId] = $this->createArchiveFixture();
        $entries = $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id');
        $transactions = $database->fetchAll('SELECT * FROM transactions ORDER BY id');
        $service->update($owner, $goalId, [
            'name' => 'Synthetic corrected goal', 'target_amount' => '600', 'target_date' => '2028-01-01',
        ]);
        $goal = $database->fetchOne(
            'SELECT * FROM goals WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $goalId]
        );
        self::assertNotNull($goal);
        self::assertSame('600', (string) $goal['target_amount']);
        self::assertSame('2028-01-01', $goal['target_date']);
        self::assertSame($entries, $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id'));
        self::assertSame($transactions, $database->fetchAll('SELECT * FROM transactions ORDER BY id'));
        $audit = $database->fetchAll(
            'SELECT owner_id, record_type, record_id, action, before_financial, after_financial '
            . 'FROM record_change_audit ORDER BY id'
        );
        self::assertCount(1, $audit);
        self::assertSame($owner, (string) $audit[0]['owner_id']);
        self::assertSame('goal', $audit[0]['record_type']);
        self::assertSame($goalId, (string) $audit[0]['record_id']);
        self::assertSame('corrected', $audit[0]['action']);
        self::assertEquals(
            ['target_amount' => '500', 'target_date' => '2027-01-01', 'status' => 'active', 'progress' => '200'],
            json_decode($audit[0]['before_financial'], true, flags: JSON_THROW_ON_ERROR)
        );
        self::assertEquals(
            ['target_amount' => '600', 'target_date' => '2028-01-01', 'status' => 'active', 'progress' => '200'],
            json_decode($audit[0]['after_financial'], true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testGoalCorrectionAuditFailureRollsBackStateAndPreservesHistory(): void
    {
        [$database, $service, $owner, $goalId] = $this->createArchiveFixture();
        $service->update($owner, $goalId, [
            'name' => 'Synthetic goal', 'target_amount' => '600', 'target_date' => '2027-01-01',
        ]);
        $parameters = ['owner' => $owner, 'id' => $goalId];
        $goalSql = 'SELECT * FROM goals WHERE owner_id = :owner AND id = :id';
        $beforeGoal = $database->fetchOne($goalSql, $parameters);
        self::assertNotNull($beforeGoal);
        $entries = $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id');
        $transactions = $database->fetchAll('SELECT * FROM transactions ORDER BY id');
        $audit = $database->fetchAll('SELECT * FROM record_change_audit ORDER BY id');
        self::assertCount(1, $audit);
        self::assertNotNull($this->pdo);
        $fault = new FailingGoalCorrectionAuditPdo($this->pdo, $owner, $goalId);
        $failingService = new GoalService(new GoalRepository(new Database($fault)));
        try {
            $failingService->update($owner, $goalId, [
                'name' => 'Synthetic corrected goal', 'target_amount' => '700', 'target_date' => '2028-01-01',
            ]);
            self::fail('The audit failure must abort goal correction.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic goal correction audit failure.', $exception->getMessage());
        }
        self::assertTrue($fault->observedUncommittedCorrection);
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($beforeGoal, $database->fetchOne($goalSql, $parameters));
        self::assertSame($entries, $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id'));
        self::assertSame($transactions, $database->fetchAll('SELECT * FROM transactions ORDER BY id'));
        self::assertSame($audit, $database->fetchAll('SELECT * FROM record_change_audit ORDER BY id'));
    }

    public function testGoalArchiveSerializesConcurrentProgressBeforeCommit(): void
    {
        [$database, , $owner, $goalId] = $this->createArchiveFixture();
        $entries = $database->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id');
        $transactions = $database->fetchAll('SELECT * FROM transactions ORDER BY id');
        self::assertNotNull($this->pdo);
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        self::assertNotFalse($server);
        $address = stream_socket_get_name($server, false);
        self::assertIsString($address);
        $token = bin2hex(random_bytes(16));
        $worker = null;
        $pipes = [];
        $socket = null;
        $observedContestedQuery = false;

        try {
            $pause = new PausingGoalArchivePdo($this->pdo, function () use (
                $owner,
                $goalId,
                $server,
                $address,
                $token,
                &$worker,
                &$pipes,
                &$socket,
                &$observedContestedQuery
            ): void {
                $worker = proc_open(
                    [PHP_BINARY, dirname(__DIR__) . '/Support/GoalProgressConcurrentWorker.php', $owner, $goalId, $address, $token],
                    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                    $pipes,
                    null,
                    null,
                    ['bypass_shell' => true]
                );
                if (!is_resource($worker)) {
                    throw new RuntimeException('The concurrent progress worker could not start.');
                }
                fclose($pipes[0]);
                unset($pipes[0]);
                $socket = stream_socket_accept($server, 5);
                if ($socket === false) {
                    throw new RuntimeException('The concurrent progress worker did not connect.');
                }
                stream_set_timeout($socket, 5);
                $ready = fgets($socket);
                if (!is_string($ready) || preg_match('/\A' . preg_quote($token, '/') . ':([1-9][0-9]*)\R\z/', $ready, $match) !== 1) {
                    throw new RuntimeException('The concurrent progress worker was not ready.');
                }
                $connectionId = $match[1];
                $statement = $this->pdo->prepare('SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = :id');
                $deadline = microtime(true) + 8;
                do {
                    $statement->execute(['id' => $connectionId]);
                    $sql = $statement->fetchColumn();
                    if (is_string($sql) && preg_match('/\ASELECT \* FROM goals WHERE owner_id = .* AND id = .* FOR UPDATE\z/i', trim($sql)) === 1) {
                        $observedContestedQuery = true;
                        break;
                    }
                    $read = [$socket];
                    $write = null;
                    $except = null;
                    if (stream_select($read, $write, $except, 0, 50000) !== 0) {
                        throw new RuntimeException('The progress operation ended before its contested query was observed.');
                    }
                } while (microtime(true) < $deadline);
                if (!$observedContestedQuery) {
                    throw new RuntimeException('The contested progress query was not observed before the deadline.');
                }
            });
            (new GoalService(new GoalRepository(new Database($pause))))->archive($owner, $goalId, []);
            self::assertTrue($observedContestedQuery);
            self::assertIsResource($socket);
            stream_set_timeout($socket, 10);
            self::assertSame("HTTP:409\n", fgets($socket));

            $verification = new Database(GoalMySqlTarget::connect());
            $goal = $verification->fetchOne(
                'SELECT status FROM goals WHERE owner_id = :owner AND id = :id',
                ['owner' => $owner, 'id' => $goalId]
            );
            self::assertNotNull($goal);
            self::assertSame('archived', $goal['status']);
            self::assertSame($entries, $verification->fetchAll('SELECT * FROM goal_progress_entries ORDER BY id'));
            self::assertSame($transactions, $verification->fetchAll('SELECT * FROM transactions ORDER BY id'));
            $audit = $verification->fetchAll(
                'SELECT owner_id, record_type, record_id, action, before_financial, after_financial '
                . 'FROM record_change_audit ORDER BY id'
            );
            self::assertCount(1, $audit);
            self::assertSame($owner, (string) $audit[0]['owner_id']);
            self::assertSame('goal', $audit[0]['record_type']);
            self::assertSame($goalId, (string) $audit[0]['record_id']);
            self::assertSame('archived', $audit[0]['action']);
            $financial = ['target_amount' => '500', 'target_date' => '2027-01-01', 'status' => 'active', 'progress' => '200'];
            self::assertEquals($financial, json_decode($audit[0]['before_financial'], true, flags: JSON_THROW_ON_ERROR));
            $financial['status'] = 'archived';
            self::assertEquals($financial, json_decode($audit[0]['after_financial'], true, flags: JSON_THROW_ON_ERROR));
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
            fclose($server);
            if (is_resource($worker)) {
                $status = proc_get_status($worker);
                if ($status['running']) {
                    proc_terminate($worker);
                }
                foreach ($pipes as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker);
            }
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pdo !== null) {
                $database = new Database($this->pdo);
                foreach ($this->owners as $owner) {
                    foreach (['record_change_audit', 'goal_progress_entries', 'goals', 'transactions'] as $table) {
                        $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $owner]);
                    }
                    $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
                }
            }
        } finally {
            try {
                if ($this->pdo !== null) {
                    GoalMySqlTarget::assertEmpty(GoalMySqlTarget::connect());
                }
            } finally {
                parent::tearDown();
            }
        }
    }

    /** @return array{Database, GoalService, string, string} */
    private function createArchiveFixture(): array
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->createOwner($database, 'goal-archive-owner@example.test');
        $database->execute(
            'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) '
            . 'VALUES (:owner, :type, :status, :amount, :date, :category)',
            ['owner' => $owner, 'type' => 'expense', 'status' => 'posted', 'amount' => '300', 'date' => '2026-01-01', 'category' => 'Synthetic']
        );
        $transactionId = (string) $this->pdo->lastInsertId();
        $service = new GoalService(new GoalRepository($database));
        $goal = $service->create($owner, ['name' => 'Synthetic goal', 'target_amount' => '500', 'target_date' => '2027-01-01']);
        $service->addEntry($owner, $goal->id, ['date' => '2026-01-01', 'amount' => '200', 'transaction_id' => $transactionId]);
        return [$database, $service, $owner, $goal->id];
    }

    private function createOwner(Database $database, string $email): string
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
}

final class FailingGoalArchiveAuditPdo extends PDO
{
    public bool $observedUncommittedArchive = false;

    public function __construct(private readonly PDO $guarded, private readonly string $owner, private readonly string $goalId)
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->guarded->setAttribute($attribute, $value);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'INSERT INTO record_change_audit')) {
            $statement = $this->guarded->prepare('SELECT status FROM goals WHERE owner_id = :owner AND id = :id');
            $statement->execute(['owner' => $this->owner, 'id' => $this->goalId]);
            $this->observedUncommittedArchive = $this->guarded->inTransaction() && $statement->fetchColumn() === 'archived';
            throw new RuntimeException('Synthetic goal archive audit failure.');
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
