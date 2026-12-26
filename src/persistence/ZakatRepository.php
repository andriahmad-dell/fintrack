<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Zakat\ZakatEstimate;
use FinTrack\Support\HttpException;
use RuntimeException;

class ZakatRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return array<string, mixed>|null */
    public function settings(string $owner): ?array
    {
        return $this->database->fetchOne(
            'SELECT salary_rate, rental_rate, custom_rate, basis, threshold_amount AS threshold, deduction_amount AS deduction '
            . 'FROM zakat_settings WHERE owner_id = :owner',
            ['owner' => $owner]
        );
    }

    /** @param array{salary_rate: string, rental_rate: string, custom_rate: ?string, basis: string, threshold: string, deduction: string} $settings */
    public function saveSettings(string $owner, array $settings): void
    {
        $this->database->execute(
            'INSERT INTO zakat_settings (owner_id, salary_rate, rental_rate, custom_rate, basis, threshold_amount, deduction_amount) '
            . 'VALUES (:owner, :salary_rate, :rental_rate, :custom_rate, :basis, :threshold, :deduction) '
            . 'ON DUPLICATE KEY UPDATE salary_rate = VALUES(salary_rate), rental_rate = VALUES(rental_rate), '
            . 'custom_rate = VALUES(custom_rate), basis = VALUES(basis), threshold_amount = VALUES(threshold_amount), '
            . 'deduction_amount = VALUES(deduction_amount)',
            ['owner' => $owner] + $settings
        );
    }

    /** @return list<array<string, mixed>> */
    public function sources(string $owner, string $period, string $basis, bool $lock = false): array
    {
        $predicate = $basis === 'earning_period'
            ? 'income.earning_period = :period'
            : 'income.received_date >= :start_date AND income.received_date <= :end_date';
        $parameters = $basis === 'earning_period'
            ? ['owner' => $owner, 'period' => $period]
            : ['owner' => $owner, 'start_date' => $period . '-01', 'end_date' => date('Y-m-t', strtotime($period . '-01'))];
        return $this->database->fetchAll(
            'SELECT income.id, income.income_type, income.amount, income.earning_period, income.received_date, '
            . 'income.source_id AS original_source_id, COALESCE(income.source_id, assignment.source_id) AS resolved_source_id, '
            . "COALESCE(source.name, income.source_name, 'Unidentified income') AS label, "
            . 'property.name AS rental_label, movement.property_id AS movement_property_id, '
            . '(SELECT MIN(rc.property_id) FROM rental_charges rc WHERE rc.owner_id = income.owner_id '
            . 'AND rc.income_record_id = income.id) AS first_charge_property_id, '
            . '(SELECT MAX(rc.property_id) FROM rental_charges rc WHERE rc.owner_id = income.owner_id '
            . 'AND rc.income_record_id = income.id) AS last_charge_property_id '
            . 'FROM income_records income LEFT JOIN zakat_income_source_assignments assignment '
            . 'ON assignment.owner_id = income.owner_id AND assignment.income_record_id = income.id '
            . 'LEFT JOIN income_sources source ON source.owner_id = income.owner_id '
            . 'AND source.id = COALESCE(income.source_id, assignment.source_id) '
            . "LEFT JOIN rental_movements movement ON movement.owner_id = income.owner_id "
            . "AND movement.income_record_id = income.id AND movement.kind = 'rent' "
            . 'LEFT JOIN rental_properties property ON property.owner_id = income.owner_id '
            . 'AND property.id = COALESCE(movement.property_id, '
            . '(SELECT MIN(rc.property_id) FROM rental_charges rc WHERE rc.owner_id = income.owner_id AND rc.income_record_id = income.id)) '
            . "WHERE income.owner_id = :owner AND income.status = 'active' AND " . $predicate
            . ' ORDER BY income.id' . ($lock ? ' FOR UPDATE' : ''),
            $parameters
        );
    }

    /** @return list<array<string, mixed>> */
    public function sourceOptions(string $owner): array
    {
        return $this->database->fetchAll(
            "SELECT id, name FROM income_sources WHERE owner_id = :owner AND status = 'active' ORDER BY name, id",
            ['owner' => $owner]
        );
    }

    public function assignSource(string $owner, string $incomeId, string $sourceId): void
    {
        $this->database->transaction(function (Database $database) use ($owner, $incomeId, $sourceId): void {
            if ($database->fetchOne('SELECT id FROM users WHERE id = :owner FOR UPDATE', ['owner' => $owner]) === null) {
                throw new HttpException(401, 'The authenticated account is unavailable.');
            }
            $income = $database->fetchOne(
                'SELECT source_id, status FROM income_records WHERE owner_id = :owner AND id = :id FOR UPDATE',
                ['owner' => $owner, 'id' => $incomeId]
            );
            if ($income === null || $income['status'] !== 'active' || $income['source_id'] !== null) {
                throw new HttpException(422, 'Select an active income record without an existing source.');
            }
            if ($database->fetchOne(
                "SELECT id FROM income_sources WHERE owner_id = :owner AND id = :id AND status = 'active' FOR UPDATE",
                ['owner' => $owner, 'id' => $sourceId]
            ) === null) {
                throw new HttpException(422, 'Select an active source that belongs to you.');
            }
            foreach (['rental_movements', 'rental_charges'] as $table) {
                if ($database->fetchOne(
                    'SELECT id FROM `' . $table . '` WHERE owner_id = :owner AND income_record_id = :income LIMIT 1 FOR UPDATE',
                    ['owner' => $owner, 'income' => $incomeId]
                ) !== null) {
                    throw new HttpException(422, 'Rental income is identified by its property.');
                }
            }
            $database->execute(
                'INSERT INTO zakat_income_source_assignments (owner_id, income_record_id, source_id) '
                . 'VALUES (:owner, :income, :source) ON DUPLICATE KEY UPDATE source_id = VALUES(source_id)',
                ['owner' => $owner, 'income' => $incomeId, 'source' => $sourceId]
            );
        });
    }

    /** @return list<ZakatEstimate> */
    public function estimates(string $owner, string $period): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM zakat_estimates WHERE owner_id = :owner AND period = :period ORDER BY id DESC',
            ['owner' => $owner, 'period' => $period]
        );
        return array_map($this->hydrate(...), $rows);
    }

    public function current(string $owner, string $period): ?ZakatEstimate
    {
        $row = $this->database->fetchOne(
            "SELECT * FROM zakat_estimates WHERE owner_id = :owner AND period = :period AND status = 'current'",
            ['owner' => $owner, 'period' => $period]
        );
        return $row === null ? null : $this->hydrate($row);
    }

    public function generationTransaction(string $owner, callable $operation): mixed
    {
        return $this->database->transaction(function (Database $database) use ($owner, $operation): mixed {
            if ($database->fetchOne('SELECT id FROM users WHERE id = :owner FOR UPDATE', ['owner' => $owner]) === null) {
                throw new HttpException(401, 'The authenticated account is unavailable.');
            }
            return $operation();
        });
    }

    /**
     * @param list<array<string, mixed>> $breakdown
     * @param array<string, mixed> $assumptions
     * @param array<string, mixed> $payments
     */
    public function saveEstimate(string $owner, string $period, array $breakdown, array $assumptions, string $formula, string $result, array $payments): ZakatEstimate
    {
        if (!$this->database->isInTransaction()) {
            throw new RuntimeException('An estimate must be saved within its generation transaction.');
        }
        $this->database->execute(
            "UPDATE zakat_estimates SET status = 'superseded' WHERE owner_id = :owner AND period = :period AND status = 'current'",
            ['owner' => $owner, 'period' => $period]
        );
        $this->database->execute(
            'INSERT INTO zakat_estimates (owner_id, period, source_breakdown, assumptions, formula, result, prior_payments_applied, status) '
            . "VALUES (:owner, :period, :sources, :assumptions, :formula, :result, :payments, 'current')",
            [
                'owner' => $owner, 'period' => $period, 'sources' => json_encode($breakdown, JSON_THROW_ON_ERROR),
                'assumptions' => json_encode($assumptions, JSON_THROW_ON_ERROR), 'formula' => $formula,
                'result' => $result, 'payments' => json_encode($payments, JSON_THROW_ON_ERROR),
            ]
        );
        $row = $this->database->fetchOne('SELECT LAST_INSERT_ID() AS id');
        if ($row === null || !isset($row['id'])) {
            throw new RuntimeException('The generated estimate could not be identified.');
        }
        return new ZakatEstimate((string) $row['id'], $owner, $period, $breakdown, $assumptions, $formula, $result, $payments, 'current');
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): ZakatEstimate
    {
        return new ZakatEstimate(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['period'],
            json_decode((string) $row['source_breakdown'], true, flags: JSON_THROW_ON_ERROR),
            json_decode((string) $row['assumptions'], true, flags: JSON_THROW_ON_ERROR),
            (string) $row['formula'],
            (string) $row['result'],
            json_decode((string) $row['prior_payments_applied'], true, flags: JSON_THROW_ON_ERROR),
            (string) $row['status']
        );
    }
}
