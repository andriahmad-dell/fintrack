<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\GoalService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\GoalMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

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
        $service->update($owner, $goal->id, ['name' => 'Archived goal', 'target_amount' => '800', 'target_date' => '2028-01-01']);
        $service->addEntry($owner, $goal->id, ['date' => '2026-03-01', 'amount' => '50']);
        $goals = $service->findAll($owner);
        self::assertSame('archived', $goals[0]->status);
        self::assertSame('650', $goals[0]->progress());
        self::assertSame('150', $goals[0]->remaining());
        self::assertCount(3, $goals[0]->entries);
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
        self::assertSame('4', (string) $database->fetchOne('SELECT COUNT(*) AS n FROM goal_progress_entries')['n']);
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            $database = new Database($this->pdo);
            foreach ($this->owners as $owner) {
                foreach (['goal_progress_entries', 'goals', 'transactions'] as $table) {
                    $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $owner]);
                }
                $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
            }
            GoalMySqlTarget::assertEmpty($this->pdo);
        }
        parent::tearDown();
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
