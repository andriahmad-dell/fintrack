<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use PDOStatement;
use RuntimeException;

final class FailingGoalCorrectionAuditPdo extends PDO
{
    public bool $observedUncommittedCorrection = false;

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
            $statement = $this->guarded->prepare('SELECT target_amount FROM goals WHERE owner_id = :owner AND id = :id');
            $statement->execute(['owner' => $this->owner, 'id' => $this->goalId]);
            $this->observedUncommittedCorrection = $this->guarded->inTransaction() && (string) $statement->fetchColumn() === '700';
            throw new RuntimeException('Synthetic goal correction audit failure.');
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
