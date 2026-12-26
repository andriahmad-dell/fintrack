<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\Money;
use FinTrack\Domain\Rentals\RentalCharge;
use FinTrack\Domain\Rentals\RentalCost;
use FinTrack\Domain\Rentals\RentalCostAllocation;
use FinTrack\Domain\Rentals\RentalDeposit;
use FinTrack\Domain\Rentals\RentalDepositMovement;
use FinTrack\Domain\Rentals\RentalLease;
use FinTrack\Domain\Rentals\RentalPayment;
use FinTrack\Domain\Rentals\RentalProperty;
use FinTrack\Domain\Rentals\RentalTenant;
use FinTrack\Domain\Rentals\RentalValidation;
use FinTrack\Domain\Rentals\RentalVacancy;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

class RentalRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function findReportRows(string $ownerId): array
    {
        RentalValidation::id($ownerId);

        return $this->database->transaction(function (Database $database) use ($ownerId): array {
            $queries = [
                'properties' => 'SELECT * FROM rental_properties WHERE owner_id = :owner_id ORDER BY id',
                'tenants' => 'SELECT * FROM rental_tenants WHERE owner_id = :owner_id ORDER BY id',
                'leases' => 'SELECT * FROM rental_leases WHERE owner_id = :owner_id ORDER BY id',
                'vacancies' => 'SELECT * FROM rental_vacancies WHERE owner_id = :owner_id ORDER BY id',
                'charges' => 'SELECT * FROM rental_charges WHERE owner_id = :owner_id ORDER BY id',
                'payments' => 'SELECT m.id, m.owner_id, m.property_id, p.charge_id, m.amount, m.movement_date, '
                    . 'm.income_record_id, m.transaction_id, t.account_id FROM rental_rent_payments p '
                    . 'INNER JOIN rental_movements m ON m.id = p.movement_id AND m.owner_id = p.owner_id '
                    . 'AND m.property_id = p.property_id '
                    . 'INNER JOIN transactions t ON t.id = m.transaction_id AND t.owner_id = m.owner_id '
                    . 'WHERE p.owner_id = :owner_id ORDER BY m.id',
                'deposits' => 'SELECT * FROM rental_deposits WHERE owner_id = :owner_id ORDER BY id',
                'deposit_movements' => 'SELECT m.id, m.owner_id, m.property_id, d.deposit_id, m.kind, m.amount, '
                    . 'm.movement_date, m.transaction_id FROM rental_deposit_movements d '
                    . 'INNER JOIN rental_movements m ON m.id = d.movement_id AND m.owner_id = d.owner_id '
                    . 'AND m.property_id = d.property_id WHERE d.owner_id = :owner_id ORDER BY m.id',
                'costs' => 'SELECT * FROM rental_costs WHERE owner_id = :owner_id ORDER BY id',
                'allocations' => 'SELECT * FROM rental_cost_allocations WHERE owner_id = :owner_id ORDER BY id',
            ];
            $rows = [];
            foreach ($queries as $name => $sql) {
                $rows[$name] = $database->fetchAll($sql, ['owner_id' => $ownerId]);
            }

            return $rows;
        });
    }

    public function createProperty(
        string $ownerId,
        string $type,
        string $name,
        string $occupancyStatus,
        ?string $notes
    ): RentalProperty {
        $property = new RentalProperty('1', $ownerId, $type, $name, $occupancyStatus, $notes);
        try {
            return $this->database->transaction(function (Database $database) use ($property): RentalProperty {
                $database->execute(
                    'INSERT INTO rental_properties (owner_id, property_type, name, occupancy_status, notes) '
                    . 'VALUES (:owner_id, :type, :name, :status, :notes)',
                    [
                        'owner_id' => $property->ownerId, 'type' => $property->propertyType, 'name' => $property->name,
                        'status' => $property->occupancyStatus, 'notes' => $property->notes,
                    ]
                );

                return new RentalProperty(
                    self::lastId($database),
                    $property->ownerId,
                    $property->propertyType,
                    $property->name,
                    $property->occupancyStatus,
                    $property->notes
                );
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, 'This property type has already been created.');
            }
            throw $exception;
        }
    }

    public function updateProperty(
        string $ownerId,
        string $propertyId,
        string $name,
        string $occupancyStatus,
        ?string $notes
    ): RentalProperty {
        new RentalProperty($propertyId, $ownerId, 'house', $name, $occupancyStatus, $notes);
        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId, $name, $occupancyStatus, $notes): RentalProperty {
            $row = $database->fetchOne(
                'SELECT id, property_type, archival_status FROM rental_properties WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                ['owner_id' => $ownerId, 'id' => $propertyId]
            );
            if ($row === null) {
                throw new HttpException(404, 'The rental property was not found.');
            }
            if ($row['archival_status'] !== 'active') {
                throw new HttpException(409, 'An archived property cannot be changed.');
            }
            $property = new RentalProperty($propertyId, $ownerId, (string) $row['property_type'], $name, $occupancyStatus, $notes);
            $database->execute(
                'UPDATE rental_properties SET name = :name, occupancy_status = :occupancy_status, notes = :notes '
                . 'WHERE owner_id = :owner_id AND id = :id',
                [
                    'name' => $property->name, 'occupancy_status' => $property->occupancyStatus, 'notes' => $property->notes,
                    'owner_id' => $ownerId, 'id' => $propertyId,
                ]
            );
            return $property;
        });
    }

    public function archiveProperty(string $ownerId, string $propertyId): RentalProperty
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId): RentalProperty {
            $parameters = ['owner_id' => $ownerId, 'id' => $propertyId];
            $row = $database->fetchOne(
                'SELECT * FROM rental_properties WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                $parameters
            );
            if ($row === null) {
                throw new HttpException(404, 'The rental property was not found.');
            }
            if ($row['archival_status'] === 'active') {
                $checks = [
                    'SELECT id FROM rental_leases WHERE owner_id = :owner_id AND property_id = :id '
                        . 'AND LOWER(status) = \'active\' AND (end_date IS NULL OR end_date >= CURRENT_DATE) LIMIT 1 FOR UPDATE',
                    'SELECT id FROM rental_charges WHERE owner_id = :owner_id AND property_id = :id '
                        .                         'AND status <> \'cancelled\' AND paid_amount < amount_due LIMIT 1 FOR UPDATE',
                    'SELECT id FROM rental_deposits WHERE owner_id = :owner_id AND property_id = :id '
                        . 'AND status NOT IN (\'refunded\', \'cancelled\') LIMIT 1 FOR UPDATE',
                    'SELECT id FROM rental_costs WHERE owner_id = :owner_id AND property_id = :id '
                        . 'AND record_status = \'active\' AND paid_date IS NULL LIMIT 1 FOR UPDATE',
                    'SELECT allocation.id FROM rental_cost_allocations AS allocation '
                        . 'INNER JOIN rental_costs AS cost ON cost.owner_id = allocation.owner_id AND cost.id = allocation.cost_id '
                        . 'WHERE allocation.owner_id = :owner_id AND allocation.property_id = :id '
                        . 'AND cost.record_status = \'active\' AND cost.paid_date IS NULL LIMIT 1 FOR UPDATE',
                ];
                foreach ($checks as $sql) {
                    if ($database->fetchOne($sql, $parameters) !== null) {
                        throw new HttpException(409, 'Clear active leases and unresolved obligations before archiving.');
                    }
                }
                $database->execute(
                    'UPDATE rental_properties SET archival_status = :status WHERE owner_id = :owner_id AND id = :id',
                    $parameters + ['status' => 'archived']
                );
                RecordChangeAudit::append(
                    $database,
                    $ownerId,
                    'rental_property',
                    $propertyId,
                    'archived',
                    ['status' => 'active'],
                    ['status' => 'archived']
                );
            }
            return new RentalProperty(
                $propertyId,
                $ownerId,
                (string) $row['property_type'],
                (string) $row['name'],
                (string) $row['occupancy_status'],
                $row['notes'] === null ? null : (string) $row['notes'],
                'archived'
            );
        });
    }

    public function createTenant(string $ownerId, ?string $alias): RentalTenant
    {
        $tenant = new RentalTenant('1', $ownerId, $alias);

        return $this->database->transaction(function (Database $database) use ($tenant): RentalTenant {
            $database->execute(
                'INSERT INTO rental_tenants (owner_id, alias) VALUES (:owner_id, :alias)',
                ['owner_id' => $tenant->ownerId, 'alias' => $tenant->alias]
            );

            return new RentalTenant(self::lastId($database), $tenant->ownerId, $tenant->alias);
        });
    }

    public function clearTenantAlias(string $ownerId, string $tenantId): RentalTenant
    {
        RentalValidation::id($ownerId);
        RentalValidation::id($tenantId);

        return $this->database->transaction(function (Database $database) use ($ownerId, $tenantId): RentalTenant {
            $tenant = $database->fetchOne(
                'SELECT id FROM rental_tenants WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                ['owner_id' => $ownerId, 'id' => $tenantId]
            );
            if ($tenant === null) {
                throw new HttpException(404, 'The tenant was not found.');
            }
            $database->execute(
                'UPDATE rental_tenants SET alias = NULL WHERE owner_id = :owner_id AND id = :id',
                ['owner_id' => $ownerId, 'id' => $tenantId]
            );

            return new RentalTenant($tenantId, $ownerId, null);
        });
    }

    public function createVacancy(string $ownerId, string $propertyId, string $startDate, ?string $endDate): RentalVacancy
    {
        new RentalVacancy('1', $ownerId, $propertyId, $startDate, $endDate);

        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId, $startDate, $endDate): RentalVacancy {
            $this->lockProperty($database, $ownerId, $propertyId);
            $parameters = ['owner_id' => $ownerId, 'property_id' => $propertyId, 'start_date' => $startDate];
            $sql = 'SELECT id FROM rental_leases WHERE owner_id = :owner_id AND property_id = :property_id '
                . 'AND BINARY LOWER(TRIM(status)) = \'active\' AND (end_date IS NULL OR end_date >= :start_date)';
            if ($endDate !== null) {
                $sql .= ' AND start_date <= :end_date';
                $parameters['end_date'] = $endDate;
            }
            if ($database->fetchOne($sql . ' FOR UPDATE', $parameters) !== null) {
                throw new HttpException(409, 'A vacancy cannot overlap an active lease.');
            }

            $database->execute(
                'INSERT INTO rental_vacancies (owner_id, property_id, start_date, end_date) '
                . 'VALUES (:owner_id, :property_id, :start_date, :end_date)',
                ['owner_id' => $ownerId, 'property_id' => $propertyId, 'start_date' => $startDate, 'end_date' => $endDate]
            );

            return new RentalVacancy(self::lastId($database), $ownerId, $propertyId, $startDate, $endDate);
        });
    }

    public function createLease(
        string $ownerId,
        string $propertyId,
        string $tenantId,
        string $startDate,
        ?string $endDate,
        string $rentAmount,
        string $frequency,
        string $status,
        ?string $notes
    ): RentalLease {
        $lease = new RentalLease('1', $ownerId, $propertyId, $tenantId, $startDate, $endDate, $rentAmount, $frequency, $status, $notes);

        return $this->database->transaction(function (Database $database) use ($lease): RentalLease {
            $this->validateLeaseRelations($database, $lease, false);
            $database->execute(
                'INSERT INTO rental_leases '
                . '(owner_id, property_id, tenant_id, start_date, end_date, rent_amount, payment_frequency, status, notes) '
                . 'VALUES (:owner_id, :property_id, :tenant_id, :start_date, :end_date, :amount, :frequency, :status, :notes)',
                [
                    'owner_id' => $lease->ownerId, 'property_id' => $lease->propertyId, 'tenant_id' => $lease->tenantId,
                    'start_date' => $lease->startDate, 'end_date' => $lease->endDate, 'amount' => $lease->rentAmount,
                    'frequency' => $lease->paymentFrequency, 'status' => $lease->status, 'notes' => $lease->notes,
                ]
            );

            return new RentalLease(
                self::lastId($database),
                $lease->ownerId,
                $lease->propertyId,
                $lease->tenantId,
                $lease->startDate,
                $lease->endDate,
                $lease->rentAmount,
                $lease->paymentFrequency,
                $lease->status,
                $lease->notes
            );
        });
    }

    public function updateLease(
        string $ownerId,
        string $propertyId,
        string $leaseId,
        string $tenantId,
        string $startDate,
        ?string $endDate,
        string $rentAmount,
        string $frequency,
        string $status,
        ?string $notes
    ): RentalLease {
        $lease = new RentalLease(
            $leaseId,
            $ownerId,
            $propertyId,
            $tenantId,
            $startDate,
            $endDate,
            $rentAmount,
            $frequency,
            $status,
            $notes
        );

        return $this->database->transaction(function (Database $database) use ($lease): RentalLease {
            $this->validateLeaseRelations($database, $lease, true);
            $current = $database->fetchOne(
                'SELECT tenant_id, start_date, end_date, rent_amount, payment_frequency, status '
                . 'FROM rental_leases WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                ['owner_id' => $lease->ownerId, 'property_id' => $lease->propertyId, 'id' => $lease->id]
            );
            if ($current === null) {
                throw new HttpException(404, 'The rental lease was not found.');
            }
            if ((string) $current['tenant_id'] !== $lease->tenantId
                || (string) $current['start_date'] !== $lease->startDate
                || (string) $current['rent_amount'] !== $lease->rentAmount
                || (string) $current['payment_frequency'] !== $lease->paymentFrequency
                || (string) $current['status'] !== $lease->status) {
                throw new HttpException(409, 'Recorded lease terms cannot be rewritten.');
            }
            $previousEnd = $current['end_date'] === null ? null : (string) $current['end_date'];
            if ($previousEnd !== $lease->endDate) {
                if ($lease->endDate === null || $lease->endDate <= date('Y-m-d')
                    || ($previousEnd !== null && $previousEnd <= date('Y-m-d'))) {
                    throw new HttpException(409, 'A lease may only be ended prospectively.');
                }
                if ($database->fetchOne(
                    'SELECT id FROM rental_charges WHERE owner_id = :owner_id AND property_id = :property_id '
                    . 'AND lease_id = :lease_id AND due_date > :end_date FOR UPDATE',
                    ['owner_id' => $lease->ownerId, 'property_id' => $lease->propertyId,
                        'lease_id' => $lease->id, 'end_date' => $lease->endDate]
                ) !== null) {
                    throw new HttpException(409, 'Existing charges extend beyond the proposed lease end.');
                }
            }
            $database->execute(
                'UPDATE rental_leases SET tenant_id = :tenant_id, start_date = :start_date, end_date = :end_date, '
                . 'rent_amount = :amount, payment_frequency = :frequency, status = :status, notes = :notes '
                . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                [
                    'tenant_id' => $lease->tenantId, 'start_date' => $lease->startDate, 'end_date' => $lease->endDate,
                    'amount' => $lease->rentAmount, 'frequency' => $lease->paymentFrequency, 'status' => $lease->status,
                    'notes' => $lease->notes, 'owner_id' => $lease->ownerId, 'property_id' => $lease->propertyId,
                    'id' => $lease->id,
                ]
            );
            RecordChangeAudit::append(
                $database,
                $lease->ownerId,
                'rental_lease',
                $lease->id,
                'corrected',
                ['end_date' => $previousEnd, 'rent_amount' => (string) $current['rent_amount']],
                ['end_date' => $lease->endDate, 'rent_amount' => $lease->rentAmount]
            );
            return $lease;
        });
    }

    private function validateLeaseRelations(Database $database, RentalLease $lease, bool $existing): void
    {
        $this->lockProperty($database, $lease->ownerId, $lease->propertyId);
        if ($existing) {
            $this->lockLease($database, $lease->ownerId, $lease->propertyId, $lease->id);
        }
        $tenant = $database->fetchOne(
            'SELECT id FROM rental_tenants WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
            ['owner_id' => $lease->ownerId, 'id' => $lease->tenantId]
        );
        if ($tenant === null) {
            throw new HttpException(404, 'The tenant was not found.');
        }

        if (strtolower($lease->status) === 'active') {
            $parameters = [
                'owner_id' => $lease->ownerId, 'property_id' => $lease->propertyId, 'start_date' => $lease->startDate,
            ];
            $sql = 'SELECT id FROM rental_vacancies WHERE owner_id = :owner_id AND property_id = :property_id '
                . 'AND (end_date IS NULL OR end_date >= :start_date)';
            if ($lease->endDate !== null) {
                $sql .= ' AND start_date <= :end_date';
                $parameters['end_date'] = $lease->endDate;
            }
            if ($database->fetchOne($sql . ' FOR UPDATE', $parameters) !== null) {
                throw new HttpException(409, 'An active lease cannot overlap a vacancy.');
            }
        }
    }

    public function createCharge(
        string $ownerId,
        string $propertyId,
        string $leaseId,
        string $dueDate,
        string $amountDue
    ): RentalCharge {
        $charge = new RentalCharge('1', $ownerId, $propertyId, $leaseId, $dueDate, $amountDue);

        return $this->database->transaction(function (Database $database) use ($charge): RentalCharge {
            $this->lockProperty($database, $charge->ownerId, $charge->propertyId);
            $this->lockLease($database, $charge->ownerId, $charge->propertyId, $charge->leaseId);
            $database->execute(
                'INSERT INTO rental_charges (owner_id, property_id, lease_id, due_date, amount_due, status) '
                . 'VALUES (:owner_id, :property_id, :lease_id, :due_date, :amount_due, :status)',
                [
                    'owner_id' => $charge->ownerId, 'property_id' => $charge->propertyId, 'lease_id' => $charge->leaseId,
                    'due_date' => $charge->dueDate, 'amount_due' => $charge->amountDue, 'status' => $charge->statusOn(date('Y-m-d')),
                ]
            );

            return new RentalCharge(
                self::lastId($database),
                $charge->ownerId,
                $charge->propertyId,
                $charge->leaseId,
                $charge->dueDate,
                $charge->amountDue
            );
        });
    }

    public function changeCharge(string $ownerId, string $propertyId, string $chargeId, ?string $dueDate, ?string $amount): RentalCharge
    {
        if ($dueDate !== null && $amount !== null) {
            RentalValidation::date($dueDate);
            $amount = RentalValidation::positiveAmount($amount);
        }
        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId, $chargeId, $dueDate, $amount): RentalCharge {
            $this->lockProperty($database, $ownerId, $propertyId);
            $parameters = ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $chargeId];
            $row = $database->fetchOne(
                'SELECT * FROM rental_charges WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                $parameters
            );
            if ($row === null) {
                throw new HttpException(404, 'The rental charge was not found.');
            }
            if ($row['status'] === 'cancelled' || (string) $row['paid_amount'] !== '0'
                || $row['paid_date'] !== null || $row['income_record_id'] !== null || $row['transaction_id'] !== null
                || $database->fetchOne(
                    'SELECT movement_id FROM rental_rent_payments WHERE owner_id = :owner_id '
                    . 'AND property_id = :property_id AND charge_id = :id FOR UPDATE',
                    $parameters
                ) !== null) {
                throw new HttpException(409, 'A paid, linked, or cancelled charge cannot be changed.');
            }
            $nextDate = $dueDate ?? (string) $row['due_date'];
            $nextAmount = $amount ?? (string) $row['amount_due'];
            $charge = new RentalCharge($chargeId, $ownerId, $propertyId, (string) $row['lease_id'], $nextDate, $nextAmount);
            $status = $dueDate === null ? 'cancelled' : $charge->statusOn(date('Y-m-d'));
            $database->execute(
                'UPDATE rental_charges SET due_date = :due_date, amount_due = :amount_due, status = :status '
                . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                $parameters + ['due_date' => $nextDate, 'amount_due' => $nextAmount, 'status' => $status]
            );
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'rental_charge',
                $chargeId,
                $dueDate === null ? 'cancelled' : 'corrected',
                ['amount' => (string) $row['amount_due'], 'due_date' => (string) $row['due_date'], 'status' => (string) $row['status']],
                ['amount' => $nextAmount, 'due_date' => $nextDate, 'status' => $status]
            );
            return $charge;
        });
    }

    /** @param array{category: string, amount: string, incurred_date: string, notes: ?string}|null $values */
    public function changeCost(string $ownerId, string $propertyId, string $costId, ?array $values): RentalCost
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId, $costId, $values): RentalCost {
            $this->lockProperty($database, $ownerId, $propertyId);
            $parameters = ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $costId];
            $row = $database->fetchOne(
                'SELECT * FROM rental_costs WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                $parameters
            );
            if ($row === null) {
                throw new HttpException(404, 'The rental cost was not found.');
            }
            if ($row['record_status'] !== 'active' || $row['paid_date'] !== null || $row['movement_id'] !== null
                || $row['transaction_id'] !== null || $row['bill_id'] !== null
                || $database->fetchOne(
                    'SELECT id FROM rental_cost_allocations WHERE owner_id = :owner_id AND cost_id = :id FOR UPDATE',
                    ['owner_id' => $ownerId, 'id' => $costId]
                ) !== null) {
                throw new HttpException(409, 'A paid, allocated, linked, or cancelled cost cannot be changed.');
            }
            $category = $values === null ? (string) $row['category'] : $values['category'];
            $amount = $values === null ? (string) $row['amount'] : $values['amount'];
            $date = $values === null ? (string) $row['incurred_date'] : $values['incurred_date'];
            $notes = $values === null ? $row['notes'] : $values['notes'];
            $cost = new RentalCost($costId, $ownerId, $propertyId, $category, $amount, $date, null, null, null, $notes, []);
            $status = $values === null ? 'cancelled' : 'active';
            $database->execute(
                'UPDATE rental_costs SET category = :category, amount = :amount, incurred_date = :incurred_date, '
                . 'notes = :notes, record_status = :status WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                $parameters + ['category' => $cost->category, 'amount' => $cost->amount, 'incurred_date' => $cost->incurredDate,
                    'notes' => $cost->notes, 'status' => $status]
            );
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'rental_cost',
                $costId,
                $values === null ? 'cancelled' : 'corrected',
                ['amount' => (string) $row['amount'], 'incurred_date' => (string) $row['incurred_date'], 'status' => 'active'],
                ['amount' => $cost->amount, 'incurred_date' => $cost->incurredDate, 'status' => $status]
            );
            return $cost;
        });
    }

    public function createDeposit(
        string $ownerId,
        string $propertyId,
        string $leaseId,
        string $amount,
        ?string $notes
    ): RentalDeposit {
        $deposit = new RentalDeposit('1', $ownerId, $propertyId, $leaseId, $amount, [], $notes);

        return $this->database->transaction(function (Database $database) use ($deposit): RentalDeposit {
            $this->lockProperty($database, $deposit->ownerId, $deposit->propertyId);
            $this->lockLease($database, $deposit->ownerId, $deposit->propertyId, $deposit->leaseId);
            $database->execute(
                'INSERT INTO rental_deposits (owner_id, property_id, lease_id, amount, status, notes) '
                . 'VALUES (:owner_id, :property_id, :lease_id, :amount, :status, :notes)',
                [
                    'owner_id' => $deposit->ownerId, 'property_id' => $deposit->propertyId, 'lease_id' => $deposit->leaseId,
                    'amount' => $deposit->amount, 'status' => 'pending', 'notes' => $deposit->notes,
                ]
            );

            return new RentalDeposit(
                self::lastId($database),
                $deposit->ownerId,
                $deposit->propertyId,
                $deposit->leaseId,
                $deposit->amount,
                [],
                $deposit->notes
            );
        });
    }

    public function changeDeposit(string $ownerId, string $propertyId, string $depositId, ?string $amount, ?string $notes): RentalDeposit
    {
        if ($amount !== null) {
            $amount = RentalValidation::positiveAmount($amount);
        }
        return $this->database->transaction(function (Database $database) use ($ownerId, $propertyId, $depositId, $amount, $notes): RentalDeposit {
            $this->lockProperty($database, $ownerId, $propertyId);
            $parameters = ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $depositId];
            $row = $database->fetchOne(
                'SELECT * FROM rental_deposits WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                $parameters
            );
            if ($row === null) {
                throw new HttpException(404, 'The rental deposit was not found.');
            }
            if ($row['status'] !== 'pending' || $row['received_date'] !== null || $row['refunded_date'] !== null
                || (string) $row['refunded_amount'] !== '0' || $row['transaction_id'] !== null
                || $database->fetchOne(
                    'SELECT movement_id FROM rental_deposit_movements WHERE owner_id = :owner_id '
                    . 'AND property_id = :property_id AND deposit_id = :id FOR UPDATE',
                    $parameters
                ) !== null) {
                throw new HttpException(409, 'A received, linked, or cancelled deposit cannot be changed.');
            }
            $nextAmount = $amount ?? (string) $row['amount'];
            $nextNotes = $amount === null ? $row['notes'] : $notes;
            $deposit = new RentalDeposit($depositId, $ownerId, $propertyId, (string) $row['lease_id'], $nextAmount, [], $nextNotes);
            $status = $amount === null ? 'cancelled' : 'pending';
            $database->execute(
                'UPDATE rental_deposits SET amount = :amount, notes = :notes, status = :status '
                . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                $parameters + ['amount' => $deposit->amount, 'notes' => $deposit->notes, 'status' => $status]
            );
            RecordChangeAudit::append(
                $database,
                $ownerId,
                'rental_deposit',
                $depositId,
                $amount === null ? 'cancelled' : 'corrected',
                ['amount' => (string) $row['amount'], 'status' => 'pending'],
                ['amount' => $deposit->amount, 'status' => $status]
            );
            return $deposit;
        });
    }

    /**
     * @param list<array{property_id: string, amount: string}> $allocations
     */
    public function createCost(
        string $ownerId,
        string $propertyId,
        string $category,
        string $amount,
        string $incurredDate,
        ?string $paidDate,
        ?string $transactionId,
        ?string $billId,
        ?string $accountId,
        bool $unallocated,
        array $allocations,
        ?string $notes
    ): RentalCost {
        if (!array_is_list($allocations)) {
            throw new InvalidArgumentException('Cost allocations must be a list.');
        }
        $validatedAllocations = [];
        foreach ($allocations as $index => $allocation) {
            if (
                !is_array($allocation) || count($allocation) !== 2
                || !is_string($allocation['property_id'] ?? null) || !is_string($allocation['amount'] ?? null)
            ) {
                throw new InvalidArgumentException('A cost allocation must contain a property and amount.');
            }
            $validatedAllocations[] = new RentalCostAllocation(
                (string) ($index + 1),
                $ownerId,
                '1',
                $allocation['property_id'],
                $allocation['amount']
            );
        }
        $cost = new RentalCost(
            '1',
            $ownerId,
            $propertyId,
            $category,
            $amount,
            $incurredDate,
            $paidDate,
            $paidDate === null ? $transactionId : ($transactionId ?? '1'),
            $billId,
            $notes,
            $validatedAllocations
        );
        if ($paidDate === null) {
            if ($accountId !== null || $unallocated) {
                throw new InvalidArgumentException('An unpaid cost cannot choose a payment account.');
            }
        } elseif ($transactionId !== null || $billId !== null) {
            if ($accountId !== null || $unallocated) {
                throw new InvalidArgumentException('An existing payment already has its account selection.');
            }
        } else {
            self::assertAccountChoice($accountId, $unallocated);
        }

        try {
            return $this->database->transaction(function (Database $database) use (
                $cost,
                $transactionId,
                $billId,
                $accountId
            ): RentalCost {
                $propertyIds = [$cost->propertyId];
                foreach ($cost->allocations as $allocation) {
                    $propertyIds[] = $allocation->propertyId;
                }
                $propertyIds = array_values(array_unique($propertyIds));
                sort($propertyIds, SORT_STRING);
                foreach ($propertyIds as $id) {
                    $this->lockProperty($database, $cost->ownerId, $id);
                }

                if ($billId !== null) {
                    $bill = $database->fetchOne(
                        'SELECT id, status, paid_date, actual_amount, transaction_id FROM bills '
                        . 'WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                        ['owner_id' => $cost->ownerId, 'id' => $billId]
                    );
                    if ($bill === null) {
                        throw new HttpException(404, 'The bill was not found.');
                    }
                    if ($bill['status'] === 'cancelled') {
                        throw new HttpException(409, 'A cancelled bill cannot be linked to a rental cost.');
                    }
                    if ($cost->paidDate === null && $bill['status'] === 'paid') {
                        throw new HttpException(422, 'The linked bill is already paid.');
                    }
                    if ($cost->paidDate !== null) {
                        if (
                            $bill['status'] !== 'paid' || (string) $bill['paid_date'] !== $cost->paidDate
                            || (string) $bill['actual_amount'] !== $cost->amount || $bill['transaction_id'] === null
                            || ($transactionId !== null && $transactionId !== (string) $bill['transaction_id'])
                        ) {
                            throw new HttpException(422, 'The bill settlement does not match the rental cost.');
                        }
                        $transactionId = (string) $bill['transaction_id'];
                    }
                }

                $movementId = null;
                if ($cost->paidDate !== null) {
                    if ($transactionId === null) {
                        $this->lockAccount($database, $cost->ownerId, $accountId);
                        $database->execute(
                            'INSERT INTO transactions '
                            . '(owner_id, transaction_type, status, amount, date, category, account_id, source_name) '
                            . 'VALUES (:owner_id, :type, :status, :amount, :date, :category, :account_id, :source_name)',
                            [
                                'owner_id' => $cost->ownerId, 'type' => 'expense', 'status' => 'posted',
                                'amount' => $cost->amount, 'date' => $cost->paidDate, 'category' => $cost->category,
                                'account_id' => $accountId, 'source_name' => 'Rental cost',
                            ]
                        );
                        $transactionId = self::lastId($database);
                    } else {
                        $transaction = $database->fetchOne(
                            'SELECT id, transaction_type, status, amount, date FROM transactions '
                            . 'WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                            ['owner_id' => $cost->ownerId, 'id' => $transactionId]
                        );
                        if (
                            $transaction === null || $transaction['transaction_type'] !== 'expense'
                            || $transaction['status'] !== 'posted' || (string) $transaction['amount'] !== $cost->amount
                            || (string) $transaction['date'] !== $cost->paidDate
                        ) {
                            throw new HttpException(422, 'Select a matching posted expense that belongs to you.');
                        }
                    }
                    $database->execute(
                        'INSERT INTO rental_movements '
                        . '(owner_id, property_id, kind, amount, movement_date, income_record_id, transaction_id) '
                        . 'VALUES (:owner_id, :property_id, :kind, :amount, :date, NULL, :transaction_id)',
                        [
                            'owner_id' => $cost->ownerId, 'property_id' => $cost->propertyId, 'kind' => 'cost',
                            'amount' => $cost->amount, 'date' => $cost->paidDate, 'transaction_id' => $transactionId,
                        ]
                    );
                    $movementId = self::lastId($database);
                }
                $database->execute(
                    'INSERT INTO rental_costs '
                    . '(owner_id, property_id, category, amount, incurred_date, paid_date, movement_id, transaction_id, bill_id, notes) '
                    . 'VALUES (:owner_id, :property_id, :category, :amount, :incurred_date, :paid_date, :movement_id, :transaction_id, :bill_id, :notes)',
                    [
                        'owner_id' => $cost->ownerId, 'property_id' => $cost->propertyId, 'category' => $cost->category,
                        'amount' => $cost->amount, 'incurred_date' => $cost->incurredDate, 'paid_date' => $cost->paidDate,
                        'movement_id' => $movementId, 'transaction_id' => $transactionId, 'bill_id' => $billId, 'notes' => $cost->notes,
                    ]
                );
                $costId = self::lastId($database);
                $savedAllocations = [];
                foreach ($cost->allocations as $allocation) {
                    $database->execute(
                        'INSERT INTO rental_cost_allocations (owner_id, cost_id, property_id, amount) '
                        . 'VALUES (:owner_id, :cost_id, :property_id, :amount)',
                        [
                            'owner_id' => $cost->ownerId, 'cost_id' => $costId,
                            'property_id' => $allocation->propertyId, 'amount' => $allocation->amount,
                        ]
                    );
                    $savedAllocations[] = new RentalCostAllocation(
                        self::lastId($database),
                        $cost->ownerId,
                        $costId,
                        $allocation->propertyId,
                        $allocation->amount
                    );
                }

                return new RentalCost(
                    $costId,
                    $cost->ownerId,
                    $cost->propertyId,
                    $cost->category,
                    $cost->amount,
                    $cost->incurredDate,
                    $cost->paidDate,
                    $transactionId,
                    $billId,
                    $cost->notes,
                    $savedAllocations
                );
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, 'The expense or bill is already linked to a rental movement.');
            }
            throw $exception;
        }
    }

    public function recordNewRentPayment(
        string $ownerId,
        string $propertyId,
        string $chargeId,
        string $amount,
        string $receivedDate,
        ?string $accountId,
        bool $unallocated
    ): RentalPayment {
        self::assertAccountChoice($accountId, $unallocated);

        return $this->recordRentPayment(
            $ownerId,
            $propertyId,
            $chargeId,
            $amount,
            $receivedDate,
            $accountId,
            null,
            null
        );
    }

    public function recordLinkedRentPayment(
        string $ownerId,
        string $propertyId,
        string $chargeId,
        string $amount,
        string $receivedDate,
        string $incomeId,
        string $transactionId
    ): RentalPayment {
        RentalValidation::id($incomeId);
        RentalValidation::id($transactionId);

        return $this->recordRentPayment(
            $ownerId,
            $propertyId,
            $chargeId,
            $amount,
            $receivedDate,
            null,
            $incomeId,
            $transactionId
        );
    }

    private function recordRentPayment(
        string $ownerId,
        string $propertyId,
        string $chargeId,
        string $amount,
        string $receivedDate,
        ?string $accountId,
        ?string $linkedIncomeId,
        ?string $linkedTransactionId
    ): RentalPayment {
        foreach ([$ownerId, $propertyId, $chargeId] as $identifier) {
            RentalValidation::id($identifier);
        }
        RentalValidation::date($receivedDate);
        $amount = RentalValidation::positiveAmount($amount);

        try {
            return $this->database->transaction(function (Database $database) use (
                $ownerId,
                $propertyId,
                $chargeId,
                $amount,
                $receivedDate,
                $accountId,
                $linkedIncomeId,
                $linkedTransactionId
            ): RentalPayment {
                $this->lockProperty($database, $ownerId, $propertyId);
                $charge = $database->fetchOne(
                    'SELECT id, owner_id, property_id, lease_id, due_date, amount_due, status FROM rental_charges '
                    . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                    ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $chargeId]
                );
                if ($charge === null) {
                    throw new HttpException(404, 'The rental charge was not found.');
                }
                if ($charge['status'] === 'cancelled') {
                    throw new HttpException(409, 'A cancelled charge cannot receive payment.');
                }

                $this->lockAccount($database, $ownerId, $accountId);

                $rows = $database->fetchAll(
                    'SELECT m.id, m.owner_id, m.property_id, p.charge_id, m.amount, m.movement_date, '
                    . 'm.income_record_id, m.transaction_id FROM rental_rent_payments AS p '
                    . 'INNER JOIN rental_movements AS m ON m.owner_id = p.owner_id '
                    . 'AND m.property_id = p.property_id AND m.id = p.movement_id '
                    . 'WHERE p.owner_id = :owner_id AND p.property_id = :property_id AND p.charge_id = :charge_id '
                    . 'FOR UPDATE',
                    ['owner_id' => $ownerId, 'property_id' => $propertyId, 'charge_id' => $chargeId]
                );
                $payments = [];
                foreach ($rows as $row) {
                    $payments[] = new RentalPayment(
                        (string) $row['id'],
                        (string) $row['owner_id'],
                        (string) $row['property_id'],
                        (string) $row['charge_id'],
                        (string) $row['amount'],
                        (string) $row['movement_date'],
                        (string) $row['income_record_id'],
                        (string) $row['transaction_id']
                    );
                }
                $current = new RentalCharge(
                    $chargeId,
                    $ownerId,
                    $propertyId,
                    (string) $charge['lease_id'],
                    (string) $charge['due_date'],
                    (string) $charge['amount_due'],
                    $payments
                );
                if (str_starts_with((string) Money::fromIdr($current->outstandingAmount())->subtract(Money::fromIdr($amount)), '-')) {
                    throw new InvalidArgumentException('The payment exceeds the outstanding rent.');
                }

                if ($linkedIncomeId !== null && $linkedTransactionId !== null) {
                    $income = $database->fetchOne(
                        'SELECT id, income_type, amount, received_date, transaction_id, status FROM income_records '
                        . 'WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                        ['owner_id' => $ownerId, 'id' => $linkedIncomeId]
                    );
                    $transaction = $database->fetchOne(
                        'SELECT id, transaction_type, status, amount, date FROM transactions '
                        . 'WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                        ['owner_id' => $ownerId, 'id' => $linkedTransactionId]
                    );
                    if (
                        $income === null || $transaction === null || $income['income_type'] !== 'other' || $income['status'] !== 'active'
                        || (string) $income['amount'] !== $amount || (string) $income['received_date'] !== $receivedDate
                        || (string) $income['transaction_id'] !== $linkedTransactionId
                        || $transaction['transaction_type'] !== 'income' || $transaction['status'] !== 'posted'
                        || (string) $transaction['amount'] !== $amount || (string) $transaction['date'] !== $receivedDate
                    ) {
                        throw new HttpException(422, 'Select matching posted income records that belong to you.');
                    }
                    $incomeId = $linkedIncomeId;
                    $transactionId = $linkedTransactionId;
                } else {
                    $database->execute(
                        'INSERT INTO transactions '
                        . '(owner_id, transaction_type, status, amount, date, category, account_id, source_name) '
                        . 'VALUES (:owner_id, :type, :status, :amount, :date, :category, :account_id, :source_name)',
                        [
                            'owner_id' => $ownerId, 'type' => 'income', 'status' => 'posted', 'amount' => $amount,
                            'date' => $receivedDate, 'category' => 'Rental income', 'account_id' => $accountId,
                            'source_name' => 'Rental rent',
                        ]
                    );
                    $transactionId = self::lastId($database);
                    $database->execute(
                        'INSERT INTO income_records '
                        . '(owner_id, income_type, amount, earning_period, received_date, source_name, transaction_id) '
                        . 'VALUES (:owner_id, :type, :amount, :period, :received_date, :source_name, :transaction_id)',
                        [
                            'owner_id' => $ownerId, 'type' => 'other', 'amount' => $amount,
                            'period' => substr((string) $charge['due_date'], 0, 7), 'received_date' => $receivedDate,
                            'source_name' => 'Rental rent', 'transaction_id' => $transactionId,
                        ]
                    );
                    $incomeId = self::lastId($database);
                }
                $database->execute(
                    'INSERT INTO rental_movements '
                    . '(owner_id, property_id, kind, amount, movement_date, income_record_id, transaction_id) '
                    . 'VALUES (:owner_id, :property_id, :kind, :amount, :date, :income_record_id, :transaction_id)',
                    [
                        'owner_id' => $ownerId, 'property_id' => $propertyId, 'kind' => 'rent', 'amount' => $amount,
                        'date' => $receivedDate, 'income_record_id' => $incomeId, 'transaction_id' => $transactionId,
                    ]
                );
                $movementId = self::lastId($database);
                $database->execute(
                    'INSERT INTO rental_rent_payments (movement_id, owner_id, property_id, charge_id, kind) '
                    . 'VALUES (:movement_id, :owner_id, :property_id, :charge_id, :kind)',
                    [
                        'movement_id' => $movementId, 'owner_id' => $ownerId, 'property_id' => $propertyId,
                        'charge_id' => $chargeId, 'kind' => 'rent',
                    ]
                );
                $payment = new RentalPayment(
                    $movementId,
                    $ownerId,
                    $propertyId,
                    $chargeId,
                    $amount,
                    $receivedDate,
                    $incomeId,
                    $transactionId
                );
                $payments[] = $payment;
                $updated = new RentalCharge(
                    $chargeId,
                    $ownerId,
                    $propertyId,
                    (string) $charge['lease_id'],
                    (string) $charge['due_date'],
                    (string) $charge['amount_due'],
                    $payments
                );
                $database->execute(
                    'UPDATE rental_charges SET paid_amount = :paid_amount, paid_date = :paid_date, status = :status, '
                    . 'income_record_id = :income_record_id, transaction_id = :transaction_id '
                    . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                    [
                        'paid_amount' => $updated->paidAmount(), 'paid_date' => $updated->paidDate(),
                        'status' => $updated->statusOn(date('Y-m-d')), 'income_record_id' => $updated->summaryIncomeRecordId(),
                        'transaction_id' => $updated->summaryTransactionId(), 'owner_id' => $ownerId,
                        'property_id' => $propertyId, 'id' => $chargeId,
                    ]
                );

                return $payment;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, 'The income is already linked to a rental movement.');
            }
            throw $exception;
        }
    }

    public function recordNewDepositMovement(
        string $ownerId,
        string $propertyId,
        string $depositId,
        string $direction,
        string $amount,
        string $date,
        ?string $accountId,
        bool $unallocated
    ): RentalDepositMovement {
        self::assertAccountChoice($accountId, $unallocated);

        return $this->recordDepositMovement(
            $ownerId,
            $propertyId,
            $depositId,
            $direction,
            $amount,
            $date,
            $accountId,
            null
        );
    }

    public function recordLinkedDepositMovement(
        string $ownerId,
        string $propertyId,
        string $depositId,
        string $direction,
        string $amount,
        string $date,
        string $transactionId
    ): RentalDepositMovement {
        RentalValidation::id($transactionId);

        return $this->recordDepositMovement(
            $ownerId,
            $propertyId,
            $depositId,
            $direction,
            $amount,
            $date,
            null,
            $transactionId
        );
    }

    private function recordDepositMovement(
        string $ownerId,
        string $propertyId,
        string $depositId,
        string $direction,
        string $amount,
        string $date,
        ?string $accountId,
        ?string $linkedTransactionId
    ): RentalDepositMovement {
        foreach ([$ownerId, $propertyId, $depositId] as $identifier) {
            RentalValidation::id($identifier);
        }
        RentalValidation::date($date);
        $amount = RentalValidation::positiveAmount($amount);
        if (!in_array($direction, ['receipt', 'refund'], true)) {
            throw new InvalidArgumentException('A deposit movement must be a receipt or refund.');
        }
        try {
            return $this->database->transaction(function (Database $database) use (
                $ownerId,
                $propertyId,
                $depositId,
                $direction,
                $amount,
                $date,
                $accountId,
                $linkedTransactionId
            ): RentalDepositMovement {
                $this->lockProperty($database, $ownerId, $propertyId);
                $row = $database->fetchOne(
                    'SELECT id, owner_id, property_id, lease_id, amount, notes, status FROM rental_deposits '
                    . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
                    ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $depositId]
                );
                if ($row === null) {
                    throw new HttpException(404, 'The rental deposit was not found.');
                }
                if ($row['status'] === 'cancelled') {
                    throw new HttpException(409, 'A cancelled deposit cannot receive movements.');
                }
                $this->lockAccount($database, $ownerId, $accountId);
                $rows = $database->fetchAll(
                    'SELECT m.id, m.owner_id, m.property_id, d.deposit_id, m.kind, m.amount, m.movement_date, m.transaction_id '
                    . 'FROM rental_deposit_movements AS d INNER JOIN rental_movements AS m '
                    . 'ON m.owner_id = d.owner_id AND m.property_id = d.property_id AND m.id = d.movement_id '
                    . 'WHERE d.owner_id = :owner_id AND d.property_id = :property_id AND d.deposit_id = :deposit_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'property_id' => $propertyId, 'deposit_id' => $depositId]
                );
                $movements = [];
                foreach ($rows as $existing) {
                    $kind = match ($existing['kind']) {
                        'deposit_receipt' => 'receipt',
                        'deposit_refund' => 'refund',
                        default => throw new RuntimeException('The saved deposit movement has an invalid classification.'),
                    };
                    $movements[] = new RentalDepositMovement(
                        (string) $existing['id'],
                        (string) $existing['owner_id'],
                        (string) $existing['property_id'],
                        (string) $existing['deposit_id'],
                        $kind,
                        (string) $existing['amount'],
                        (string) $existing['movement_date'],
                        (string) $existing['transaction_id']
                    );
                }
                $deposit = new RentalDeposit(
                    $depositId,
                    $ownerId,
                    $propertyId,
                    (string) $row['lease_id'],
                    (string) $row['amount'],
                    $movements,
                    $row['notes'] === null ? null : (string) $row['notes']
                );
                $available = $direction === 'receipt'
                    ? Money::fromIdr($deposit->amount)->subtract(Money::fromIdr($deposit->receivedAmount()))
                    : Money::fromIdr($deposit->liabilityAmount());
                if (str_starts_with((string) $available->subtract(Money::fromIdr($amount)), '-')) {
                    throw new InvalidArgumentException('The deposit movement exceeds the available amount.');
                }

                $kind = $direction === 'receipt' ? 'deposit_receipt' : 'deposit_refund';
                if ($linkedTransactionId !== null) {
                    $transaction = $database->fetchOne(
                        'SELECT id, transaction_type, status, amount, date FROM transactions '
                        . 'WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
                        ['owner_id' => $ownerId, 'id' => $linkedTransactionId]
                    );
                    if (
                        $transaction === null || $transaction['transaction_type'] !== 'rental_' . $kind
                        || $transaction['status'] !== 'posted' || (string) $transaction['amount'] !== $amount
                        || (string) $transaction['date'] !== $date
                    ) {
                        throw new HttpException(422, 'Select a matching posted deposit movement that belongs to you.');
                    }
                    $transactionId = $linkedTransactionId;
                } else {
                    $database->execute(
                        'INSERT INTO transactions '
                        . '(owner_id, transaction_type, status, amount, date, category, account_id, source_name) '
                        . 'VALUES (:owner_id, :type, :status, :amount, :date, :category, :account_id, :source_name)',
                        [
                            'owner_id' => $ownerId, 'type' => 'rental_' . $kind, 'status' => 'posted', 'amount' => $amount,
                            'date' => $date, 'category' => 'Rental deposit', 'account_id' => $accountId,
                            'source_name' => 'Rental deposit',
                        ]
                    );
                    $transactionId = self::lastId($database);
                }
                $database->execute(
                    'INSERT INTO rental_movements '
                    . '(owner_id, property_id, kind, amount, movement_date, income_record_id, transaction_id) '
                    . 'VALUES (:owner_id, :property_id, :kind, :amount, :date, NULL, :transaction_id)',
                    [
                        'owner_id' => $ownerId, 'property_id' => $propertyId, 'kind' => $kind, 'amount' => $amount,
                        'date' => $date, 'transaction_id' => $transactionId,
                    ]
                );
                $movementId = self::lastId($database);
                $database->execute(
                    'INSERT INTO rental_deposit_movements (movement_id, owner_id, property_id, deposit_id, kind) '
                    . 'VALUES (:movement_id, :owner_id, :property_id, :deposit_id, :kind)',
                    [
                        'movement_id' => $movementId, 'owner_id' => $ownerId, 'property_id' => $propertyId,
                        'deposit_id' => $depositId, 'kind' => $kind,
                    ]
                );
                $movement = new RentalDepositMovement(
                    $movementId,
                    $ownerId,
                    $propertyId,
                    $depositId,
                    $direction,
                    $amount,
                    $date,
                    $transactionId
                );
                $movements[] = $movement;
                $updated = new RentalDeposit(
                    $depositId,
                    $ownerId,
                    $propertyId,
                    (string) $row['lease_id'],
                    (string) $row['amount'],
                    $movements
                );
                $receivedDate = null;
                $refundedDate = null;
                foreach ($movements as $item) {
                    if ($item->direction === 'receipt' && ($receivedDate === null || $item->date < $receivedDate)) {
                        $receivedDate = $item->date;
                    }
                    if ($item->direction === 'refund' && ($refundedDate === null || $item->date > $refundedDate)) {
                        $refundedDate = $item->date;
                    }
                }
                $status = $updated->refundedAmount() !== '0'
                    ? ($updated->liabilityAmount() === '0' ? 'refunded' : 'partially_refunded')
                    : ($updated->receivedAmount() === $updated->amount ? 'held' : 'partially_received');
                $database->execute(
                    'UPDATE rental_deposits SET received_date = :received_date, refunded_amount = :refunded_amount, '
                    . 'refunded_date = :refunded_date, status = :status, transaction_id = :transaction_id '
                    . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
                    [
                        'received_date' => $receivedDate, 'refunded_amount' => $updated->refundedAmount(),
                        'refunded_date' => $refundedDate, 'status' => $status,
                        'transaction_id' => $updated->summaryTransactionId(), 'owner_id' => $ownerId,
                        'property_id' => $propertyId, 'id' => $depositId,
                    ]
                );

                return $movement;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, 'The deposit transaction is already linked to a rental movement.');
            }
            throw $exception;
        }
    }

    private static function assertAccountChoice(?string $accountId, bool $unallocated): void
    {
        if (($accountId === null) !== $unallocated) {
            throw new InvalidArgumentException('Choose an account or explicitly choose unallocated.');
        }
        if ($accountId !== null) {
            RentalValidation::id($accountId);
        }
    }

    private function lockAccount(Database $database, string $ownerId, ?string $accountId): void
    {
        if ($accountId === null) {
            return;
        }
        $account = $database->fetchOne(
            'SELECT id FROM accounts WHERE owner_id = :owner_id AND id = :id AND status = :status FOR UPDATE',
            ['owner_id' => $ownerId, 'id' => $accountId, 'status' => 'active']
        );
        if ($account === null) {
            throw new HttpException(422, 'Select an active account that belongs to you.');
        }
    }

    private function lockProperty(Database $database, string $ownerId, string $propertyId): void
    {
        $property = $database->fetchOne(
            'SELECT id, archival_status FROM rental_properties WHERE owner_id = :owner_id AND id = :id FOR UPDATE',
            ['owner_id' => $ownerId, 'id' => $propertyId]
        );
        if ($property === null) {
            throw new HttpException(404, 'The rental property was not found.');
        }
        if ($property['archival_status'] !== 'active') {
            throw new HttpException(409, 'An archived property cannot receive new activity.');
        }

    }

    private function lockLease(Database $database, string $ownerId, string $propertyId, string $leaseId): void
    {
        $lease = $database->fetchOne(
            'SELECT id FROM rental_leases WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id FOR UPDATE',
            ['owner_id' => $ownerId, 'property_id' => $propertyId, 'id' => $leaseId]
        );
        if ($lease === null) {
            throw new HttpException(404, 'The rental lease was not found.');
        }
    }

    private static function lastId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');
        if ($row === null || !isset($row['id'])) {
            throw new RuntimeException('The rental record could not be identified.');
        }
        $id = (string) $row['id'];
        RentalValidation::id($id);

        return $id;
    }
}
