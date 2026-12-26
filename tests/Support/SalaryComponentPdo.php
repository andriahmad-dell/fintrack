<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use PDOStatement;
use RuntimeException;

final class SalaryComponentPdo extends PDO
{
    public array $salary = [
        'id' => '12', 'owner_id' => '42', 'income_type' => 'salary', 'status' => 'active', 'source_id' => null,
        'amount' => '80000', 'earning_period' => '2026-05', 'received_date' => null,
        'source_name' => null, 'notes' => null, 'fiscal_year' => null, 'fiscal_quarter' => null,
        'transaction_id' => null, 'seed_source_key' => null, 'seed_payload_hash' => null,
    ];
    public array $components = [[
        'id' => '1', 'owner_id' => '42', 'income_record_id' => '12', 'component_type' => 'base_salary',
        'amount' => '80000', 'notes' => null, 'seed_source_key' => null, 'seed_payload_hash' => null,
    ]];
    public ?array $review = null;
    public bool $rentalLinked = false;
    public bool $failAudit = false;
    public array $audit = [];
    public array $statements = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $active = false;
    private array $snapshot = [];

    public function __construct()
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SalaryComponentStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        $this->snapshot = [$this->salary, $this->components, $this->review, $this->audit];
        return $this->active = true;
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function commit(): bool
    {
        $this->commits++;
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        [$this->salary, $this->components, $this->review, $this->audit] = $this->snapshot;
        $this->rollbacks++;
        $this->active = false;
        return true;
    }
}

final class SalaryComponentStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private SalaryComponentPdo $pdo, private string $sql)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->statements[] = $this->sql;
        if (str_starts_with($this->sql, 'INSERT INTO record_change_audit')) {
            if ($this->pdo->failAudit) {
                throw new RuntimeException('Audit write failed.');
            }
            $this->pdo->audit[] = $this->parameters;
        } elseif (str_starts_with($this->sql, 'UPDATE income_records SET')) {
            foreach (['amount', 'earning_period', 'received_date', 'status'] as $field) {
                if (array_key_exists(':' . $field, $this->parameters)) {
                    $this->pdo->salary[$field] = $this->parameters[':' . $field];
                }
            }
        } elseif (str_starts_with($this->sql, 'UPDATE salary_components SET')) {
            foreach ($this->pdo->components as &$component) {
                if ($component['id'] === $this->parameters[':id']) {
                    foreach (['component_type', 'amount', 'notes'] as $field) {
                        $component[$field] = $this->parameters[':' . $field];
                    }
                }
            }
            unset($component);
        } elseif (str_starts_with($this->sql, 'INSERT INTO salary_components')) {
            $this->pdo->components[] = [
                'id' => '2', 'owner_id' => $this->parameters[':owner_id'],
                'income_record_id' => $this->parameters[':income_id'],
                'component_type' => $this->parameters[':component_type'], 'amount' => $this->parameters[':amount'],
                'notes' => $this->parameters[':notes'], 'seed_source_key' => null, 'seed_payload_hash' => null,
            ];
        } elseif (!str_starts_with($this->sql, 'SELECT ')) {
            throw new RuntimeException('Unexpected financial write in salary test.');
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM income_records')) {
            if (
                ($this->parameters[':owner_id'] ?? null) !== $this->pdo->salary['owner_id']
                || ($this->parameters[':income_id'] ?? null) !== $this->pdo->salary['id']
            ) {
                return false;
            }
            return $this->pdo->salary;
        }
        if (str_contains($this->sql, 'FROM payslip_reviews')) {
            if (
                !str_contains($this->sql, 'owner_id = :owner_id')
                || !str_contains($this->sql, 'salary_record_id = :income_id')
                || !str_contains($this->sql, 'approval_status = :approval_status')
                || !str_contains($this->sql, 'FOR UPDATE')
                || !$this->pdo->inTransaction()
            ) {
                throw new RuntimeException('The approved review lookup must be owner-scoped and locked.');
            }
            $review = $this->pdo->review;
            return $review !== null
                && $review['owner_id'] === $this->parameters[':owner_id']
                && $review['salary_record_id'] === $this->parameters[':income_id']
                && $review['approval_status'] === $this->parameters[':approval_status']
                ? ['id' => $review['id']] : false;
        }
        if (str_contains($this->sql, 'FROM rental_charges') || str_contains($this->sql, 'FROM rental_movements')) {
            return $this->pdo->rentalLinked ? ['id' => '20'] : false;
        }
        throw new RuntimeException('Unexpected salary test query.');
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM income_records AS income')) {
            $row = $this->pdo->salary;
            $where = strstr($this->sql, 'WHERE income.owner_id =');
            if (($this->parameters[':owner_id'] ?? null) !== $row['owner_id']
                || ($this->parameters[':income_type'] ?? null) !== $row['income_type']
                || (is_string($where) && str_contains($where, "income.status = 'active'") && $row['status'] !== 'active')) {
                return [];
            }
            $period = $this->parameters[':earning_period'] ?? $this->parameters[':period'] ?? null;
            if ($period !== null && $row['earning_period'] !== $period) {
                return [];
            }
            if (isset($this->parameters[':start_date'])
                && ($row['received_date'] === null || $row['received_date'] < $this->parameters[':start_date']
                    || $row['received_date'] >= $this->parameters[':end_date'])) {
                return [];
            }
            return [$row];
        }
        if (!str_contains($this->sql, 'FROM salary_components')) {
            throw new RuntimeException('Unexpected salary test query.');
        }
        return array_values(array_filter(
            $this->pdo->components,
            fn (array $row): bool => $row['owner_id'] === $this->parameters[':owner_id']
                && $row['income_record_id'] === $this->parameters[':income_id']
        ));
    }
}
