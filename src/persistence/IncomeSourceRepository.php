<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\IncomeSource;
use FinTrack\Domain\Finance\IncomeSourceConflictException;
use FinTrack\Support\HttpException;
use PDOException;
use RuntimeException;

final class IncomeSourceRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<IncomeSource>
     */
    public function findAllByOwner(string $ownerId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id, owner_id, name, status FROM income_sources '
            . 'WHERE owner_id = :owner_id ORDER BY name, id',
            ['owner_id' => $ownerId]
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function findByOwnerAndId(string $ownerId, string $sourceId): ?IncomeSource
    {
        $row = $this->database->fetchOne(
            'SELECT id, owner_id, name, status FROM income_sources '
            . 'WHERE owner_id = :owner_id AND id = :source_id',
            ['owner_id' => $ownerId, 'source_id' => $sourceId]
        );

        return $row === null ? null : $this->hydrate($row);
    }

    public function create(string $ownerId, string $name): IncomeSource
    {
        try {
            return $this->database->transaction(function (Database $database) use ($ownerId, $name): IncomeSource {
                $database->execute(
                    'INSERT INTO income_sources (owner_id, name, status) '
                    . 'VALUES (:owner_id, :name, :status)',
                    ['owner_id' => $ownerId, 'name' => $name, 'status' => 'active']
                );
                $source = $this->findByOwnerAndId($ownerId, $this->lastInsertedId($database));

                if ($source === null) {
                    throw new RuntimeException('The newly created income source could not be loaded.');
                }

                return $source;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new IncomeSourceConflictException('name');
            }

            throw $exception;
        }
    }

    public function setStatus(string $ownerId, string $sourceId, string $status): IncomeSource
    {
        if ($this->findByOwnerAndId($ownerId, $sourceId) === null) {
            throw new HttpException(404, 'The income source was not found.');
        }

        $this->database->execute(
            'UPDATE income_sources SET status = :status WHERE owner_id = :owner_id AND id = :source_id',
            ['status' => $status, 'owner_id' => $ownerId, 'source_id' => $sourceId]
        );
        $updated = $this->findByOwnerAndId($ownerId, $sourceId);

        if ($updated === null) {
            throw new HttpException(404, 'The income source was not found.');
        }

        return $updated;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): IncomeSource
    {
        return new IncomeSource(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['name'],
            (string) $row['status']
        );
    }

    private function lastInsertedId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null || !is_string($row['id']) && !is_int($row['id'])) {
            throw new RuntimeException('The newly created income source ID could not be loaded.');
        }

        return (string) $row['id'];
    }
}
