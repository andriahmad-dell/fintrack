<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use Closure;
use PDO;
use PDOStatement;

final class PausingGoalArchivePdo extends PDO
{
    public function __construct(private readonly PDO $guarded, private readonly Closure $beforeCommit)
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->guarded->setAttribute($attribute, $value);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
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
        ($this->beforeCommit)();
        return $this->guarded->commit();
    }

    public function rollBack(): bool
    {
        return $this->guarded->rollBack();
    }
}
