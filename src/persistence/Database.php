<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;
use InvalidArgumentException;

final class Database
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function connect(array $config): self
    {
        foreach (['dsn', 'username', 'password'] as $key) {
            if (!array_key_exists($key, $config) || !is_string($config[$key])) {
                throw new InvalidArgumentException(sprintf('Database configuration %s must be a string.', $key));
            }
        }

        if (!str_starts_with($config['dsn'], 'mysql:')) {
            throw new InvalidArgumentException('FinTrack database connections must use MySQL.');
        }

        $options = $config['options'] ?? [];

        if (!is_array($options)) {
            throw new InvalidArgumentException('Database options must be an array.');
        }

        $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
        $options[PDO::ATTR_DEFAULT_FETCH_MODE] = PDO::FETCH_ASSOC;
        $options[PDO::ATTR_EMULATE_PREPARES] = false;

        return new self(new PDO($config['dsn'], $config['username'], $config['password'], $options));
    }

    /**
     * @param array<int|string, scalar|null> $parameters
     */
    public function execute(string $sql, array $parameters = []): PDOStatement
    {
        if (trim($sql) === '') {
            throw new InvalidArgumentException('SQL statement must not be empty.');
        }

        $statement = $this->pdo->prepare($sql);

        if ($statement === false) {
            throw new RuntimeException('Database could not prepare the statement.');
        }

        foreach ($parameters as $placeholder => $value) {
            if (!is_null($value) && !is_bool($value) && !is_int($value) && !is_string($value)) {
                throw new InvalidArgumentException('Database parameters must be scalar values.');
            }

            if (is_int($placeholder)) {
                $parameter = $placeholder + 1;
            } else {
                if (preg_match('/\A:?[A-Za-z][A-Za-z0-9_]*\z/', $placeholder) !== 1) {
                    throw new InvalidArgumentException('Named database placeholders must be valid identifiers.');
                }

                $parameter = str_starts_with($placeholder, ':') ? $placeholder : ':' . $placeholder;
            }

            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };

            $statement->bindValue($parameter, $value, $type);
        }

        if (!$statement->execute()) {
            throw new RuntimeException('Database could not execute the statement.');
        }

        return $statement;
    }

    /**
     * @param array<int|string, scalar|null> $parameters
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $parameters = []): ?array
    {
        $row = $this->execute($sql, $parameters)->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, scalar|null> $parameters
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $parameters = []): array
    {
        return $this->execute($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function transaction(callable $operation): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new RuntimeException('Nested database transactions are not supported.');
        }

        if (!$this->pdo->beginTransaction()) {
            throw new RuntimeException('Database could not start a transaction.');
        }

        try {
            $result = $operation($this);

            if (!$this->pdo->commit()) {
                throw new RuntimeException('Database could not commit the transaction.');
            }

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction() && !$this->pdo->rollBack()) {
                throw new RuntimeException('Database could not roll back the transaction.', 0, $exception);
            }

            throw $exception;
        }
    }

    public function isInTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    private function setAttribute(int $attribute, mixed $value): void
    {
        if (!$this->pdo->setAttribute($attribute, $value)) {
            throw new RuntimeException('Database could not apply a required connection setting.');
        }
    }
}
