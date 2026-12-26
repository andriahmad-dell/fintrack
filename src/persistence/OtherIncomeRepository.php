<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use DateTimeImmutable;
use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Support\HttpException;
use RuntimeException;

class OtherIncomeRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<IncomeRecord>
     */
    public function findForPeriod(string $ownerId, string $period, string $basis): array
    {
        if ($basis === 'earning_period') {
            $predicate = 'income.earning_period = :period';
            $parameters = ['owner_id' => $ownerId, 'period' => $period];
        } elseif ($basis === 'received_date') {
            $start = new DateTimeImmutable($period . '-01');
            $predicate = 'income.received_date >= :start_date AND income.received_date < :end_date';
            $parameters = [
                'owner_id' => $ownerId,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $start->modify('+1 month')->format('Y-m-d'),
            ];
        } else {
            throw new \InvalidArgumentException('The other-income reporting basis is invalid.');
        }

        $rows = $this->database->fetchAll(
            'SELECT income.id, income.owner_id, income.income_type, income.source_id, income.amount, '
            . 'income.earning_period, income.received_date, '
            . 'COALESCE(income.source_name, source.name) AS source_name, income.notes, '
            . 'income.fiscal_year, income.fiscal_quarter, income.transaction_id, '
            . 'income.seed_source_key, income.seed_payload_hash, income.status, '
            . IncomeMutationGuard::reviewAvailabilitySql() . ' AS changeable '
            . 'FROM income_records AS income '
            . 'LEFT JOIN income_sources AS source '
            . 'ON source.owner_id = income.owner_id AND source.id = income.source_id '
            . 'WHERE income.owner_id = :owner_id AND income.income_type = :income_type '
            . 'AND ' . $predicate . ' ORDER BY income.received_date, income.earning_period, income.id',
            $parameters + ['income_type' => 'other']
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array{
     *     source_id: string,
     *     amount: string,
     *     earning_period: string,
     *     received_date: string,
     *     notes: ?string,
     *     fiscal_year: ?int,
     *     fiscal_quarter: ?int
     * } $values
     */
    public function create(string $ownerId, array $values): IncomeRecord
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $values): IncomeRecord {
                $source = $database->fetchOne(
                    'SELECT name FROM income_sources '
                    . 'WHERE owner_id = :owner_id AND id = :source_id AND status = :status FOR UPDATE',
                    ['owner_id' => $ownerId, 'source_id' => $values['source_id'], 'status' => 'active']
                );

                if ($source === null) {
                    throw new HttpException(422, 'Select an active income source.');
                }

                $database->execute(
                    'INSERT INTO income_records '
                    . '(owner_id, income_type, source_id, amount, earning_period, received_date, source_name, '
                    . 'notes, fiscal_year, fiscal_quarter, transaction_id, seed_source_key, seed_payload_hash) '
                    . 'VALUES (:owner_id, :income_type, :source_id, :amount, :earning_period, :received_date, '
                    . ':source_name, :notes, :fiscal_year, :fiscal_quarter, NULL, NULL, NULL)',
                    [
                        'owner_id' => $ownerId,
                        'income_type' => 'other',
                        'source_id' => $values['source_id'],
                        'amount' => $values['amount'],
                        'earning_period' => $values['earning_period'],
                        'received_date' => $values['received_date'],
                        'source_name' => (string) $source['name'],
                        'notes' => $values['notes'],
                        'fiscal_year' => $values['fiscal_year'],
                        'fiscal_quarter' => $values['fiscal_quarter'],
                    ]
                );
                $incomeId = $this->lastInsertedId($database);
                $income = $this->findByOwnerAndId($ownerId, $incomeId);

                if ($income === null) {
                    throw new RuntimeException('The newly created other-income record could not be loaded.');
                }

                return $income;
            }
        );
    }

    /** @param array{amount: string, earning_period: string, received_date: string}|null $values */
    public function change(string $ownerId, string $incomeId, ?array $values): IncomeRecord
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $incomeId, $values): IncomeRecord {
            $row = IncomeMutationGuard::lock($database, $ownerId, $incomeId, 'other');
            $parameters = ['owner_id' => $ownerId, 'income_id' => $incomeId];
            $before = ['amount' => (string) $row['amount'], 'earning_period' => (string) $row['earning_period'],
                'received_date' => $row['received_date'], 'status' => 'active'];
            if ($values === null) {
                $database->execute(
                    'UPDATE income_records SET status = :status WHERE owner_id = :owner_id AND id = :income_id',
                    $parameters + ['status' => 'void']
                );
                $after = $before;
                $after['status'] = 'void';
            } else {
                $database->execute(
                    'UPDATE income_records SET amount = :amount, earning_period = :earning_period, received_date = :received_date '
                    . 'WHERE owner_id = :owner_id AND id = :income_id',
                    $parameters + $values
                );
                $after = $values + ['status' => 'active'];
            }
            RecordChangeAudit::append($database, $ownerId, 'income', $incomeId, $values === null ? 'voided' : 'corrected', $before, $after);
            return $this->findByOwnerAndId($ownerId, $incomeId)
                ?? throw new RuntimeException('The changed income could not be loaded.');
        });
    }

    private function findByOwnerAndId(string $ownerId, string $incomeId): ?IncomeRecord
    {
        $row = $this->database->fetchOne(
            'SELECT income.id, income.owner_id, income.income_type, income.source_id, income.amount, '
            . 'income.earning_period, income.received_date, '
            . 'COALESCE(income.source_name, source.name) AS source_name, income.notes, '
            . 'income.fiscal_year, income.fiscal_quarter, income.transaction_id, '
            . 'income.seed_source_key, income.seed_payload_hash, income.status '
            . 'FROM income_records AS income '
            . 'LEFT JOIN income_sources AS source '
            . 'ON source.owner_id = income.owner_id AND source.id = income.source_id '
            . 'WHERE income.owner_id = :owner_id AND income.id = :income_id AND income.income_type = :income_type',
            ['owner_id' => $ownerId, 'income_id' => $incomeId, 'income_type' => 'other']
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): IncomeRecord
    {
        return new IncomeRecord(
            id: (string) $row['id'],
            ownerId: (string) $row['owner_id'],
            incomeType: (string) $row['income_type'],
            sourceId: $row['source_id'] === null ? null : (string) $row['source_id'],
            amount: (string) $row['amount'],
            earningPeriod: (string) $row['earning_period'],
            receivedDate: $row['received_date'] === null ? null : (string) $row['received_date'],
            sourceName: $row['source_name'] === null ? null : (string) $row['source_name'],
            notes: $row['notes'] === null ? null : (string) $row['notes'],
            fiscalYear: $row['fiscal_year'] === null ? null : (int) $row['fiscal_year'],
            fiscalQuarter: $row['fiscal_quarter'] === null ? null : (int) $row['fiscal_quarter'],
            transactionId: $row['transaction_id'] === null ? null : (string) $row['transaction_id'],
            seedSourceKey: $row['seed_source_key'] === null ? null : (string) $row['seed_source_key'],
            seedPayloadHash: $row['seed_payload_hash'] === null ? null : (string) $row['seed_payload_hash'],
            components: [],
            status: (string) $row['status'],
            changeable: (bool) ($row['changeable'] ?? false)
        );
    }

    private function lastInsertedId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null || !is_string($row['id']) && !is_int($row['id'])) {
            throw new RuntimeException('The newly created other-income ID could not be loaded.');
        }

        return (string) $row['id'];
    }
}
