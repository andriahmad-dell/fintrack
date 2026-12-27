<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Consumption\ConsumptionRecord;
use FinTrack\Support\HttpException;
use RuntimeException;

class ConsumptionRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @param array<string, mixed> $values */
    public function create(string $ownerId, array $values): ConsumptionRecord
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $values): ConsumptionRecord {
            $this->assertCanonicalLinks($database, $ownerId, $values['transaction_id'], $values['bill_id']);
            $database->execute(
                'INSERT INTO consumption_records '
                . '(owner_id, category, `date`, period, amount, quantity, unit, transaction_id, bill_id, source_name, notes) '
                . 'VALUES (:owner_id, :category, :date, :period, :amount, :quantity, :unit, :transaction_id, :bill_id, :source_name, :notes)',
                ['owner_id' => $ownerId] + $values
            );
            $id = (string) $database->fetchOne('SELECT LAST_INSERT_ID() AS id')['id'];
            return $this->findByOwnerAndId($ownerId, $id)
                ?? throw new RuntimeException('The consumption record could not be loaded.');
        });
    }

    /** @param array<string, mixed> $values */
    public function update(string $ownerId, string $recordId, array $values): ConsumptionRecord
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $recordId, $values): ConsumptionRecord {
            $current = $database->fetchOne(
                'SELECT id FROM consumption_records WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                ['owner_id' => $ownerId, 'id' => $recordId]
            );
            if ($current === null) {
                throw new HttpException(404, 'The consumption record was not found.');
            }
            $this->assertCanonicalLinks($database, $ownerId, $values['transaction_id'], $values['bill_id']);
            $database->execute(
                'UPDATE consumption_records SET category = :category, `date` = :date, period = :period, '
                . 'amount = :amount, quantity = :quantity, unit = :unit, transaction_id = :transaction_id, '
                . 'bill_id = :bill_id, source_name = :source_name, notes = :notes '
                . 'WHERE owner_id = :owner_id AND id = :id',
                ['owner_id' => $ownerId, 'id' => $recordId] + $values
            );
            return $this->findByOwnerAndId($ownerId, $recordId)
                ?? throw new RuntimeException('The consumption record could not be loaded.');
        });
    }

    public function findByOwnerAndId(string $ownerId, string $recordId): ?ConsumptionRecord
    {
        $row = $this->database->fetchOne(
            'SELECT * FROM consumption_records WHERE owner_id = :owner_id AND id = :id',
            ['owner_id' => $ownerId, 'id' => $recordId]
        );
        return $row === null ? null : $this->hydrate($row);
    }

    /** @return list<array<string, mixed>> */
    public function findRows(string $ownerId, string $startDate, string $endDate, ?string $category = null): array
    {
        $sql = 'SELECT * FROM consumption_records WHERE owner_id = :owner_id '
            . 'AND `date` >= :start_date AND `date` <= :end_date';
        $parameters = ['owner_id' => $ownerId, 'start_date' => $startDate, 'end_date' => $endDate];
        if ($category !== null) {
            $sql .= ' AND category = :category';
            $parameters['category'] = $category;
        }
        $sql .= ' ORDER BY `date`, id';
        return $this->database->fetchAll($sql, $parameters);
    }

    /** @return list<ConsumptionRecord> */
    public function findForPeriod(string $ownerId, string $startDate, string $endDate, ?string $category = null): array
    {
        return array_map($this->hydrate(...), $this->findRows($ownerId, $startDate, $endDate, $category));
    }

    /** @param mixed $transactionId @param mixed $billId */
    private function assertCanonicalLinks(Database $database, string $ownerId, mixed $transactionId, mixed $billId): void
    {
        if ($transactionId !== null) {
            $row = $database->fetchOne(
                "SELECT id FROM transactions WHERE owner_id = :owner_id AND id = :id "
                . "AND transaction_type = 'expense' AND status = 'posted'",
                ['owner_id' => $ownerId, 'id' => $transactionId]
            );
            if ($row === null) {
                throw new HttpException(404, 'The linked expense was not found.');
            }
        }
        if ($billId !== null) {
            $row = $database->fetchOne(
                "SELECT id FROM bills WHERE owner_id = :owner_id AND id = :id "
                . "AND status = 'paid' AND transaction_id IS NOT NULL",
                ['owner_id' => $ownerId, 'id' => $billId]
            );
            if ($row === null) {
                throw new HttpException(404, 'The linked bill settlement was not found.');
            }
        }
    }

    /** @param array<string,mixed> $row */
    private function hydrate(array $row): ConsumptionRecord
    {
        return new ConsumptionRecord(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['category'],
            (string) $row['date'],
            (string) $row['period'],
            (string) $row['amount'],
            $row['quantity'] === null ? null : (string) $row['quantity'],
            $row['unit'] === null ? null : (string) $row['unit'],
            $row['transaction_id'] === null ? null : (string) $row['transaction_id'],
            $row['bill_id'] === null ? null : (string) $row['bill_id'],
            $row['source_name'] === null ? null : (string) $row['source_name'],
            $row['notes'] === null ? null : (string) $row['notes']
        );
    }
}
