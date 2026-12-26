<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use RuntimeException;

final class RentalService
{
    public function __construct(private readonly RentalRepository $repository)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function write(string $ownerId, string $operation, ?string $propertyId, ?string $recordId, array $input): array
    {
        RentalValidation::id($ownerId);
        $allowed = match ($operation) {
            'property' => ['property_type', 'name', 'occupancy_status', 'notes'],
            'update_property' => ['name', 'occupancy_status', 'notes'],
            'archive_property' => [],
            'tenant' => ['alias'],
            'clear_alias' => [],
            'lease' => ['lease_id', 'tenant_id', 'start_date', 'end_date', 'rent_amount', 'payment_frequency', 'status', 'notes'],
            'vacancy' => ['start_date', 'end_date'],
            'charge' => ['lease_id', 'due_date', 'amount_due'],
            'correct_charge' => ['due_date', 'amount_due'],
            'cancel_charge' => [],
            'payment' => ['amount', 'received_date', 'account_id', 'unallocated', 'income_record_id', 'transaction_id'],
            'deposit' => ['lease_id', 'amount', 'notes'],
            'correct_deposit' => ['amount', 'notes'],
            'cancel_deposit' => [],
            'deposit_movement' => ['direction', 'amount', 'date', 'account_id', 'unallocated', 'transaction_id'],
            'cost' => ['category', 'amount', 'incurred_date', 'paid_date', 'transaction_id', 'bill_id', 'account_id', 'unallocated', 'allocations', 'notes'],
            'correct_cost' => ['category', 'amount', 'incurred_date', 'notes'],
            'cancel_cost' => [],
            default => throw new InvalidArgumentException('Unsupported rental operation.'),
        };
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException('The request contains an unsupported field.');
            }
        }
        if ($propertyId !== null) {
            RentalValidation::id($propertyId);
        }
        if ($recordId !== null) {
            RentalValidation::id($recordId);
        }
        $required = static function (string $key) use ($input): string {
            $value = $input[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException('A required rental field is missing.');
            }
            return $value;
        };
        $optional = static function (string $key) use ($input): ?string {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }
            if (!is_string($value)) {
                throw new InvalidArgumentException('A rental field has an invalid value.');
            }
            return $value;
        };
        $unallocated = $input['unallocated'] ?? false;
        if (!is_bool($unallocated)) {
            throw new InvalidArgumentException('The account choice must be explicit.');
        }

        $entity = match ($operation) {
            'property' => $this->repository->createProperty(
                $ownerId,
                $required('property_type'),
                $required('name'),
                $required('occupancy_status'),
                $optional('notes')
            ),
            'update_property' => $this->repository->updateProperty(
                $ownerId,
                $propertyId ?? '',
                $required('name'),
                $required('occupancy_status'),
                $optional('notes')
            ),
            'archive_property' => $this->repository->archiveProperty($ownerId, $propertyId ?? ''),
            'tenant' => $this->repository->createTenant($ownerId, $optional('alias')),
            'clear_alias' => $this->repository->clearTenantAlias($ownerId, $recordId ?? ''),
            'lease' => $optional('lease_id') === null
                ? $this->repository->createLease(
                    $ownerId,
                    $propertyId ?? '',
                    $required('tenant_id'),
                    $required('start_date'),
                    $optional('end_date'),
                    $required('rent_amount'),
                    $required('payment_frequency'),
                    $required('status'),
                    $optional('notes')
                )
                : $this->repository->updateLease(
                    $ownerId,
                    $propertyId ?? '',
                    $required('lease_id'),
                    $required('tenant_id'),
                    $required('start_date'),
                    $optional('end_date'),
                    $required('rent_amount'),
                    $required('payment_frequency'),
                    $required('status'),
                    $optional('notes')
                ),
            'vacancy' => $this->repository->createVacancy(
                $ownerId,
                $propertyId ?? '',
                $required('start_date'),
                $optional('end_date')
            ),
            'charge' => $this->repository->createCharge(
                $ownerId,
                $propertyId ?? '',
                $required('lease_id'),
                $required('due_date'),
                $required('amount_due')
            ),
            'correct_charge' => $this->repository->changeCharge(
                $ownerId,
                $propertyId ?? '',
                $recordId ?? '',
                $required('due_date'),
                $required('amount_due')
            ),
            'cancel_charge' => $this->repository->changeCharge(
                $ownerId,
                $propertyId ?? '',
                $recordId ?? '',
                null,
                null
            ),
            'payment' => $this->writePayment($ownerId, $propertyId ?? '', $recordId ?? '', $input),
            'deposit' => $this->repository->createDeposit(
                $ownerId,
                $propertyId ?? '',
                $required('lease_id'),
                $required('amount'),
                $optional('notes')
            ),
            'correct_deposit' => $this->repository->changeDeposit(
                $ownerId,
                $propertyId ?? '',
                $recordId ?? '',
                $required('amount'),
                $optional('notes')
            ),
            'cancel_deposit' => $this->repository->changeDeposit(
                $ownerId,
                $propertyId ?? '',
                $recordId ?? '',
                null,
                null
            ),
            'deposit_movement' => $this->writeDepositMovement($ownerId, $propertyId ?? '', $recordId ?? '', $input),
            'cost' => $this->repository->createCost(
                $ownerId,
                $propertyId ?? '',
                $required('category'),
                $required('amount'),
                $required('incurred_date'),
                $optional('paid_date'),
                $optional('transaction_id'),
                $optional('bill_id'),
                $optional('account_id'),
                $unallocated,
                $this->allocations($input),
                $optional('notes')
            ),
            'correct_cost' => $this->repository->changeCost($ownerId, $propertyId ?? '', $recordId ?? '', [
                'category' => $required('category'), 'amount' => $required('amount'),
                'incurred_date' => $required('incurred_date'), 'notes' => $optional('notes'),
            ]),
            'cancel_cost' => $this->repository->changeCost($ownerId, $propertyId ?? '', $recordId ?? '', null),
        };

        $result = get_object_vars($entity);
        if (in_array($operation, ['cancel_charge', 'cancel_deposit', 'cancel_cost'], true)) {
            $result['status'] = 'cancelled';
        }
        return $result;
    }

    /** @param array<string, mixed> $input */
    private function writePayment(string $ownerId, string $propertyId, string $chargeId, array $input): RentalPayment
    {
        $amount = $this->inputString($input, 'amount');
        $date = $this->inputString($input, 'received_date');
        $income = $input['income_record_id'] ?? null;
        $transaction = $input['transaction_id'] ?? null;
        $account = $input['account_id'] ?? null;
        $unallocated = $input['unallocated'] ?? false;
        if ($income !== null || $transaction !== null) {
            if (!is_string($income) || !is_string($transaction) || $account !== null || $unallocated !== false) {
                throw new InvalidArgumentException('Select matching existing income and transaction without a new account choice.');
            }
            return $this->repository->recordLinkedRentPayment($ownerId, $propertyId, $chargeId, $amount, $date, $income, $transaction);
        }
        if ($account !== null && !is_string($account)) {
            throw new InvalidArgumentException('Select a valid account.');
        }
        return $this->repository->recordNewRentPayment($ownerId, $propertyId, $chargeId, $amount, $date, $account, $unallocated);
    }

    /** @param array<string, mixed> $input */
    private function writeDepositMovement(string $ownerId, string $propertyId, string $depositId, array $input): RentalDepositMovement
    {
        $direction = $this->inputString($input, 'direction');
        $amount = $this->inputString($input, 'amount');
        $date = $this->inputString($input, 'date');
        $transaction = $input['transaction_id'] ?? null;
        $account = $input['account_id'] ?? null;
        $unallocated = $input['unallocated'] ?? false;
        if ($transaction !== null) {
            if (!is_string($transaction) || $account !== null || $unallocated !== false) {
                throw new InvalidArgumentException('Select an existing transaction without a new account choice.');
            }
            return $this->repository->recordLinkedDepositMovement($ownerId, $propertyId, $depositId, $direction, $amount, $date, $transaction);
        }
        if ($account !== null && !is_string($account)) {
            throw new InvalidArgumentException('Select a valid account.');
        }
        return $this->repository->recordNewDepositMovement($ownerId, $propertyId, $depositId, $direction, $amount, $date, $account, $unallocated);
    }

    /** @param array<string, mixed> $input */
    private function inputString(array $input, string $key): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('A required rental field is missing.');
        }
        return $value;
    }

    /** @param array<string, mixed> $input
     * @return list<array{property_id: string, amount: string}>
     */
    private function allocations(array $input): array
    {
        $allocations = $input['allocations'] ?? [];
        if (!is_array($allocations) || !array_is_list($allocations)) {
            throw new InvalidArgumentException('Cost allocations must be a list.');
        }
        foreach ($allocations as $allocation) {
            if (
                !is_array($allocation) || count($allocation) !== 2
                || !is_string($allocation['property_id'] ?? null) || !is_string($allocation['amount'] ?? null)
            ) {
                throw new InvalidArgumentException('A cost allocation must contain a property and amount.');
            }
        }
        return $allocations;
    }

    /**
     * @return array{properties: array<string, array<string, mixed>>, combined: array<string, string>}
     */
    public function report(string $ownerId, string $startDate, string $endDate, ?string $propertyId = null): array
    {
        $this->validateReport($ownerId, $startDate, $endDate, $propertyId);
        $rows = $this->repository->findReportRows($ownerId);
        return $this->reportRows($ownerId, $startDate, $endDate, $propertyId, $rows);
    }

    /**
     * @return array{data: array<string, list<array<string, mixed>>>, report: array<string, mixed>}
     */
    public function dashboard(string $ownerId, string $startDate, string $endDate): array
    {
        $this->validateReport($ownerId, $startDate, $endDate, null);
        $rows = $this->repository->findReportRows($ownerId);
        return ['data' => $rows, 'report' => $this->reportRows($ownerId, $startDate, $endDate, null, $rows)];
    }

    private function validateReport(string $ownerId, string $startDate, string $endDate, ?string $propertyId): void
    {
        RentalValidation::id($ownerId);
        RentalValidation::date($startDate);
        RentalValidation::date($endDate);
        if ($endDate < $startDate) {
            throw new InvalidArgumentException('The report end date cannot precede its start date.');
        }
        if ($propertyId !== null) {
            RentalValidation::id($propertyId);
        }
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array{properties: array<string, array<string, mixed>>, combined: array<string, string>}
     */
    private function reportRows(string $ownerId, string $startDate, string $endDate, ?string $propertyId, array $rows): array
    {
        $properties = [];
        foreach ($rows['properties'] as $row) {
            if ((string) $row['owner_id'] !== $ownerId) {
                throw new RuntimeException('Rental report contains an unexpected owner.');
            }
            $id = (string) $row['id'];
            if ($propertyId === null || $id === $propertyId) {
                $properties[$id] = [
                    'id' => $id,
                    'property_type' => (string) $row['property_type'],
                    'name' => (string) $row['name'],
                    'occupancy_status' => (string) $row['occupancy_status'],
                    'notes' => $row['notes'],
                    'leases' => [],
                    'vacancies' => [],
                    'charges' => [],
                ];
            }
        }
        if ($propertyId !== null && !isset($properties[$propertyId])) {
            throw new HttpException(404, 'The property was not found.');
        }

        $payments = [];
        foreach ($rows['payments'] as $row) {
            $this->assertOwner($row, $ownerId);
            if (!isset($properties[(string) $row['property_id']])) {
                continue;
            }
            $payment = new RentalPayment(
                (string) $row['id'],
                $ownerId,
                (string) $row['property_id'],
                (string) $row['charge_id'],
                (string) $row['amount'],
                (string) $row['movement_date'],
                (string) $row['income_record_id'],
                (string) $row['transaction_id']
            );
            $payments[$payment->chargeId][] = $payment;
        }

        $charges = [];
        foreach ($rows['charges'] as $row) {
            $this->assertOwner($row, $ownerId);
            if (!isset($properties[(string) $row['property_id']])) {
                continue;
            }
            if ($row['status'] === 'cancelled') {
                $properties[(string) $row['property_id']]['charges'][] = [
                    'id' => (string) $row['id'], 'due_date' => (string) $row['due_date'],
                    'amount_due' => (string) $row['amount_due'], 'paid_amount' => '0',
                    'outstanding_amount' => '0', 'status' => 'cancelled',
                ];
                continue;
            }
            $id = (string) $row['id'];
            $charges[] = new RentalCharge(
                $id,
                $ownerId,
                (string) $row['property_id'],
                (string) $row['lease_id'],
                (string) $row['due_date'],
                (string) $row['amount_due'],
                $payments[$id] ?? []
            );
        }

        $allocations = [];
        foreach ($rows['allocations'] as $row) {
            $this->assertOwner($row, $ownerId);
            $allocation = new RentalCostAllocation(
                (string) $row['id'],
                $ownerId,
                (string) $row['cost_id'],
                (string) $row['property_id'],
                (string) $row['amount']
            );
            $allocations[$allocation->costId][] = $allocation;
        }
        $costs = [];
        foreach ($rows['costs'] as $row) {
            $this->assertOwner($row, $ownerId);
            if ($row['record_status'] === 'cancelled') {
                continue;
            }
            $id = (string) $row['id'];
            $costAllocations = $allocations[$id] ?? [];
            $relevant = $costAllocations === [] && isset($properties[(string) $row['property_id']]);
            foreach ($costAllocations as $allocation) {
                $relevant = $relevant || isset($properties[$allocation->propertyId]);
            }
            if (!$relevant) {
                continue;
            }
            $costs[] = new RentalCost(
                $id,
                $ownerId,
                (string) $row['property_id'],
                (string) $row['category'],
                (string) $row['amount'],
                (string) $row['incurred_date'],
                $row['paid_date'] === null ? null : (string) $row['paid_date'],
                $row['transaction_id'] === null ? null : (string) $row['transaction_id'],
                $row['bill_id'] === null ? null : (string) $row['bill_id'],
                $row['notes'],
                $costAllocations
            );
        }

        $flow = RentalCashFlow::forPeriod(
            $ownerId,
            array_map('strval', array_keys($properties)),
            $charges,
            $costs,
            $startDate,
            $endDate
        );
        foreach ($properties as $id => &$property) {
            $property += $flow['properties'][$id] + [
                'rent_due' => '0', 'rent_outstanding' => '0', 'deposits_held' => '0',
            ];
        }
        unset($property);

        foreach ($charges as $charge) {
            $id = $charge->propertyId;
            $paidThroughEnd = Money::fromIdr('0');
            foreach ($charge->payments as $payment) {
                if ($payment->receivedDate <= $endDate) {
                    $paidThroughEnd = $paidThroughEnd->add(Money::fromIdr($payment->amount));
                }
            }
            $remaining = Money::fromIdr($charge->amountDue)->subtract($paidThroughEnd);
            $properties[$id]['charges'][] = [
                'id' => $charge->id, 'due_date' => $charge->dueDate, 'amount_due' => $charge->amountDue,
                'paid_amount' => (string) $paidThroughEnd, 'outstanding_amount' => (string) $remaining,
                'status' => $charge->statusOn($endDate),
            ];
            if ($charge->dueDate >= $startDate && $charge->dueDate <= $endDate) {
                $properties[$id]['rent_due'] = self::add($properties[$id]['rent_due'], $charge->amountDue);
            }
            if ($charge->dueDate <= $endDate) {
                $properties[$id]['rent_outstanding'] = self::add(
                    $properties[$id]['rent_outstanding'],
                    (string) $remaining
                );
            }
        }

        $depositMovements = [];
        foreach ($rows['deposit_movements'] as $row) {
            $this->assertOwner($row, $ownerId);
            if (!isset($properties[(string) $row['property_id']])) {
                continue;
            }
            $direction = match ($row['kind']) {
                'deposit_receipt' => 'receipt',
                'deposit_refund' => 'refund',
                default => throw new RuntimeException('Unexpected deposit movement kind.'),
            };
            $movement = new RentalDepositMovement(
                (string) $row['id'],
                $ownerId,
                (string) $row['property_id'],
                (string) $row['deposit_id'],
                $direction,
                (string) $row['amount'],
                (string) $row['movement_date'],
                (string) $row['transaction_id']
            );
            $depositMovements[$movement->depositId][] = $movement;
        }
        foreach ($rows['deposits'] as $row) {
            $this->assertOwner($row, $ownerId);
            if (!isset($properties[(string) $row['property_id']])) {
                continue;
            }
            $id = (string) $row['id'];
            $movements = $depositMovements[$id] ?? [];
            new RentalDeposit(
                $id,
                $ownerId,
                (string) $row['property_id'],
                (string) $row['lease_id'],
                (string) $row['amount'],
                $movements,
                $row['notes']
            );
            foreach ($movements as $movement) {
                if ($movement->date <= $endDate) {
                    $amount = Money::fromIdr($movement->amount);
                    $held = Money::fromIdr($properties[$movement->propertyId]['deposits_held']);
                    $properties[$movement->propertyId]['deposits_held'] = (string) (
                        $movement->direction === 'receipt' ? $held->add($amount) : $held->subtract($amount)
                    );
                }
            }
        }

        foreach (['leases', 'vacancies'] as $type) {
            foreach ($rows[$type] as $row) {
                $this->assertOwner($row, $ownerId);
                $id = (string) $row['property_id'];
                if (
                    isset($properties[$id]) && $row['start_date'] <= $endDate
                    && ($row['end_date'] === null || $row['end_date'] >= $startDate)
                ) {
                    unset($row['owner_id']);
                    $properties[$id][$type][] = $row;
                }
            }
        }

        $combined = $flow['combined'] + ['rent_due' => '0', 'rent_outstanding' => '0', 'deposits_held' => '0'];
        foreach ($properties as $property) {
            foreach (['rent_due', 'rent_outstanding', 'deposits_held'] as $key) {
                $combined[$key] = self::add($combined[$key], $property[$key]);
            }
        }

        return ['properties' => $properties, 'combined' => $combined];
    }

    /** @param array<string, mixed> $row */
    private function assertOwner(array $row, string $ownerId): void
    {
        if ((string) $row['owner_id'] !== $ownerId) {
            throw new RuntimeException('Rental report contains an unexpected owner.');
        }
    }

    private static function add(string $left, string $right): string
    {
        return (string) Money::fromIdr($left)->add(Money::fromIdr($right));
    }
}
