<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryComponent;
use FinTrack\Support\HttpException;
use RuntimeException;

final class SalaryRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<IncomeRecord>
     */
    public function findForPeriod(string $ownerId, string $earningPeriod): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM income_records '
            . 'WHERE owner_id = :owner_id AND income_type = :income_type AND earning_period = :earning_period '
            . 'ORDER BY received_date, id',
            ['owner_id' => $ownerId, 'income_type' => 'salary', 'earning_period' => $earningPeriod]
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function findByOwnerAndId(string $ownerId, string $incomeId): ?IncomeRecord
    {
        $row = $this->database->fetchOne(
            'SELECT * FROM income_records WHERE owner_id = :owner_id AND id = :income_id '
            . 'AND income_type = :income_type',
            ['owner_id' => $ownerId, 'income_id' => $incomeId, 'income_type' => 'salary']
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * @param array{
     *     income_type: string,
     *     source_id: ?string,
     *     amount: string,
     *     earning_period: string,
     *     received_date: ?string,
     *     source_name: ?string,
     *     notes: ?string,
     *     fiscal_year: ?int,
     *     fiscal_quarter: ?int,
     *     transaction_id: ?string
     * } $values
     * @param list<array{component_type: string, amount: string, notes: ?string}> $components
     */
    public function create(string $ownerId, array $values, array $components): IncomeRecord
    {
        return $this->database->transaction(
            fn (Database $database): IncomeRecord => $this->createWithinTransaction($ownerId, $values, $components)
        );
    }

    /**
     * @param array{
     *     income_type: string,
     *     source_id: ?string,
     *     amount: string,
     *     earning_period: string,
     *     received_date: ?string,
     *     source_name: ?string,
     *     notes: ?string,
     *     fiscal_year: ?int,
     *     fiscal_quarter: ?int,
     *     transaction_id: ?string
     * } $values
     * @param list<array{component_type: string, amount: string, notes: ?string}> $components
     */
    public function createWithinTransaction(string $ownerId, array $values, array $components): IncomeRecord
    {
        if (!$this->database->isInTransaction()) {
            throw new RuntimeException('Salary persistence requires the caller transaction.');
        }

        $database = $this->database;
        $database->execute(
            'INSERT INTO income_records '
            . '(owner_id, income_type, source_id, amount, earning_period, received_date, source_name, notes, '
            . 'fiscal_year, fiscal_quarter, transaction_id, seed_source_key, seed_payload_hash) '
            . 'VALUES (:owner_id, :income_type, :source_id, :amount, :earning_period, :received_date, '
            . ':source_name, :notes, :fiscal_year, :fiscal_quarter, :transaction_id, NULL, NULL)',
            [
                'owner_id' => $ownerId,
                'income_type' => $values['income_type'],
                'source_id' => $values['source_id'],
                'amount' => $values['amount'],
                'earning_period' => $values['earning_period'],
                'received_date' => $values['received_date'],
                'source_name' => $values['source_name'],
                'notes' => $values['notes'],
                'fiscal_year' => $values['fiscal_year'],
                'fiscal_quarter' => $values['fiscal_quarter'],
                'transaction_id' => $values['transaction_id'],
            ]
        );
        $incomeId = $this->lastInsertedId($database);

        foreach ($components as $component) {
            $this->insertComponent($database, $ownerId, $incomeId, $component);
        }

        $income = $this->findByOwnerAndId($ownerId, $incomeId);

        if ($income === null) {
            throw new RuntimeException('The newly created salary record could not be loaded.');
        }

        return $income;
    }

    /**
     * @param array{component_type: string, amount: string, notes: ?string} $component
     */
    public function addComponent(string $ownerId, string $incomeId, array $component): IncomeRecord
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $incomeId, $component): IncomeRecord {
                $income = $database->fetchOne(
                    'SELECT id, income_type FROM income_records '
                    . 'WHERE owner_id = :owner_id AND id = :income_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'income_id' => $incomeId]
                );

                if ($income === null || $income['income_type'] !== 'salary') {
                    throw new HttpException(404, 'The salary record was not found.');
                }

                $this->insertComponent($database, $ownerId, $incomeId, $component);
                $updated = $this->findByOwnerAndId($ownerId, $incomeId);

                if ($updated === null) {
                    throw new RuntimeException('The updated salary record could not be loaded.');
                }

                return $updated;
            }
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): IncomeRecord
    {
        $ownerId = (string) $row['owner_id'];
        $incomeId = (string) $row['id'];
        $components = $this->database->fetchAll(
            'SELECT * FROM salary_components '
            . 'WHERE owner_id = :owner_id AND income_record_id = :income_id ORDER BY id',
            ['owner_id' => $ownerId, 'income_id' => $incomeId]
        );

        return new IncomeRecord(
            id: $incomeId,
            ownerId: $ownerId,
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
            components: array_map(
                static fn (array $component): SalaryComponent => new SalaryComponent(
                    id: (string) $component['id'],
                    ownerId: (string) $component['owner_id'],
                    incomeRecordId: (string) $component['income_record_id'],
                    componentType: (string) $component['component_type'],
                    amount: (string) $component['amount'],
                    notes: $component['notes'] === null ? null : (string) $component['notes'],
                    seedSourceKey: $component['seed_source_key'] === null
                        ? null
                        : (string) $component['seed_source_key'],
                    seedPayloadHash: $component['seed_payload_hash'] === null
                        ? null
                        : (string) $component['seed_payload_hash']
                ),
                $components
            )
        );
    }

    /**
     * @param array{component_type: string, amount: string, notes: ?string} $component
     */
    private function insertComponent(
        Database $database,
        string $ownerId,
        string $incomeId,
        array $component
    ): void {
        $database->execute(
            'INSERT INTO salary_components '
            . '(owner_id, income_record_id, component_type, amount, notes, seed_source_key, seed_payload_hash) '
            . 'VALUES (:owner_id, :income_id, :component_type, :amount, :notes, NULL, NULL)',
            [
                'owner_id' => $ownerId,
                'income_id' => $incomeId,
                'component_type' => $component['component_type'],
                'amount' => $component['amount'],
                'notes' => $component['notes'],
            ]
        );
    }

    private function lastInsertedId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null || !is_string($row['id']) && !is_int($row['id'])) {
            throw new RuntimeException('The newly inserted record ID could not be loaded.');
        }

        return (string) $row['id'];
    }
}
