<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use PDOStatement;
use RuntimeException;

final class FailingContributionAuditPdo extends PDO
{
    public bool $observedUncommittedMovement = false;

    public function __construct(
        private readonly PDO $guarded,
        private readonly string $owner,
        private readonly string $transactionId,
        private readonly string $expectedAmount,
        private readonly string $expectedStatus
    ) {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->guarded->setAttribute($attribute, $value);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'INSERT INTO contribution_audit')) {
            $statement = $this->guarded->prepare('SELECT amount, status FROM transactions WHERE owner_id = :owner AND id = :id');
            $statement->execute(['owner' => $this->owner, 'id' => $this->transactionId]);
            $movement = $statement->fetch(PDO::FETCH_ASSOC);
            $this->observedUncommittedMovement = $this->guarded->inTransaction()
                && is_array($movement)
                && (string) $movement['amount'] === $this->expectedAmount
                && $movement['status'] === $this->expectedStatus;
            throw new RuntimeException('Synthetic contribution audit failure.');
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
