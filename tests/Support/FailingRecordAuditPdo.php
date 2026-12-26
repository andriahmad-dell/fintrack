<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use Closure;
use PDO;
use PDOStatement;
use RuntimeException;

final class FailingRecordAuditPdo extends PDO
{
    public bool $observedTransaction = false;

    public function __construct(private readonly PDO $guarded, private readonly Closure $observe)
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->guarded->setAttribute($attribute, $value);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'INSERT INTO record_change_audit')) {
            $this->observedTransaction = $this->guarded->inTransaction();
            ($this->observe)($this->guarded);
            throw new RuntimeException('Synthetic record audit failure.');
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
