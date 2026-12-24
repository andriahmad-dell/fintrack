<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Persistence;

use FinTrack\Persistence\Database;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    public function testItUsesPreparedStatementsAndTypedParameters(): void
    {
        $pdo = new RecordingPdo();
        $database = new Database($pdo);

        $database->execute('SELECT id FROM records WHERE owner_id = :owner_id', [':owner_id' => 101]);

        self::assertSame('SELECT id FROM records WHERE owner_id = :owner_id', $pdo->lastSql);
        self::assertSame([':owner_id' => 101], $pdo->statement->parameters);
        self::assertSame(PDO::PARAM_INT, $pdo->statement->types[':owner_id']);
    }

    public function testItRejectsFloatingPointQueryParameters(): void
    {
        $pdo = new RecordingPdo();

        $this->expectException(\InvalidArgumentException::class);
        (new Database($pdo))->execute('SELECT :amount', ['amount' => 12.5]);
    }

    public function testItRejectsNonMySqlConnectionStrings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Database::connect(['dsn' => 'sqlite::memory:', 'username' => '', 'password' => '']);
    }

    public function testItCommitsSuccessfulTransactions(): void
    {
        $pdo = new RecordingPdo();
        $database = new Database($pdo);

        $result = $database->transaction(static fn (Database $connection): string => 'committed');

        self::assertSame('committed', $result);
        self::assertSame(1, $pdo->beginCount);
        self::assertSame(1, $pdo->commitCount);
        self::assertSame(0, $pdo->rollbackCount);
    }

    public function testItRollsBackFailedTransactionsAndRethrowsTheError(): void
    {
        $pdo = new RecordingPdo();
        $database = new Database($pdo);
        $failure = new RuntimeException('synthetic failure');

        try {
            $database->transaction(static function () use ($failure): void {
                throw $failure;
            });
            self::fail('The transaction failure was swallowed.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame(1, $pdo->beginCount);
        self::assertSame(0, $pdo->commitCount);
        self::assertSame(1, $pdo->rollbackCount);
    }

    public function testItDoesNotStartNestedTransactions(): void
    {
        $pdo = new RecordingPdo();
        $pdo->transactionActive = true;

        $this->expectException(RuntimeException::class);
        (new Database($pdo))->transaction(static fn (): null => null);
    }
}

final class RecordingPdo extends PDO
{
    public ?string $lastSql = null;
    public ?RecordingStatement $statement = null;
    public int $beginCount = 0;
    public int $commitCount = 0;
    public int $rollbackCount = 0;
    public bool $transactionActive = false;

    public function __construct()
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->lastSql = $query;
        $this->statement = new RecordingStatement();

        return $this->statement;
    }

    public function beginTransaction(): bool
    {
        ++$this->beginCount;
        $this->transactionActive = true;

        return true;
    }

    public function commit(): bool
    {
        ++$this->commitCount;
        $this->transactionActive = false;

        return true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbackCount;
        $this->transactionActive = false;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }
}

final class RecordingStatement extends PDOStatement
{
    public array $parameters = [];
    public array $types = [];

    public function __construct()
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        $this->types[$param] = $type;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->parameters = $params;
        }

        return true;
    }
}
