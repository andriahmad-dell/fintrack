<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\Bill;
use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\BillSeries;
use FinTrack\Support\HttpException;
use RuntimeException;

final class BillRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<Bill>
     */
    public function findForMonth(string $ownerId, string $month): array
    {
        $startDate = $month . '-01';
        $endDate = (new \DateTimeImmutable($startDate))->modify('last day of this month')->format('Y-m-d');
        $rows = $this->database->fetchAll(
            'SELECT b.*, t.notes AS settlement_notes, '
            . "(b.status IN ('scheduled', 'unpaid') AND b.transaction_id IS NULL AND b.paid_date IS NULL "
            . 'AND b.actual_amount IS NULL AND NOT EXISTS (SELECT 1 FROM rental_costs rc '
            . 'WHERE rc.owner_id = b.owner_id AND rc.bill_id = b.id)) AS changeable '
            . 'FROM bills AS b '
            . 'LEFT JOIN transactions AS t '
            . 'ON t.owner_id = b.owner_id AND t.id = b.transaction_id '
            . 'WHERE b.owner_id = :owner_id '
            . 'AND ((b.due_date >= :due_start AND b.due_date <= :due_end) '
            . 'OR (b.paid_date >= :paid_start AND b.paid_date <= :paid_end)) '
            . 'ORDER BY b.due_date, b.id',
            [
                'owner_id' => $ownerId,
                'due_start' => $startDate,
                'due_end' => $endDate,
                'paid_start' => $startDate,
                'paid_end' => $endDate,
            ]
        );

        return array_map($this->hydrateBill(...), $rows);
    }

    public function findByOwnerAndId(string $ownerId, string $billId): ?Bill
    {
        $row = $this->database->fetchOne(
            'SELECT b.*, t.notes AS settlement_notes '
            . 'FROM bills AS b LEFT JOIN transactions AS t '
            . 'ON t.owner_id = b.owner_id AND t.id = b.transaction_id '
            . 'WHERE b.owner_id = :owner_id AND b.id = :bill_id',
            ['owner_id' => $ownerId, 'bill_id' => $billId]
        );

        return $row === null ? null : $this->hydrateBill($row);
    }

    /** @param array{name: string, category: string, due_date: string, notes: ?string} $values */
    public function correctOccurrence(string $ownerId, string $billId, array $values): Bill
    {
        return $this->mutateOccurrence($ownerId, $billId, $values);
    }

    public function cancelOccurrence(string $ownerId, string $billId): Bill
    {
        return $this->mutateOccurrence($ownerId, $billId, null);
    }

    /** @param array{name: string, category: string, due_date: string, notes: ?string}|null $values */
    private function mutateOccurrence(string $ownerId, string $billId, ?array $values): Bill
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $billId, $values): Bill {
            $parameters = ['owner_id' => $ownerId, 'bill_id' => $billId];
            $row = $database->fetchOne(
                'SELECT *, NULL AS settlement_notes FROM bills WHERE owner_id = :owner_id AND id = :bill_id FOR UPDATE',
                $parameters
            );
            if ($row === null) {
                throw new HttpException(404, 'The bill was not found.');
            }
            if (!in_array($row['status'], ['scheduled', 'unpaid'], true)
                || $row['transaction_id'] !== null || $row['paid_date'] !== null || $row['actual_amount'] !== null) {
                throw new BillConflictException('status', 'Only an unlinked unpaid bill can be changed.');
            }
            if ($database->fetchOne(
                'SELECT id FROM rental_costs WHERE owner_id = :owner_id AND bill_id = :bill_id FOR UPDATE',
                $parameters
            ) !== null) {
                throw new BillConflictException('status', 'A bill linked to a rental cost cannot be changed.');
            }
            $before = ['status' => (string) $row['status'], 'due_date' => (string) $row['due_date']];
            if ($values === null) {
                $database->execute(
                    'UPDATE bills SET status = :status WHERE owner_id = :owner_id AND id = :bill_id',
                    $parameters + ['status' => 'cancelled']
                );
                $after = ['status' => 'cancelled', 'due_date' => (string) $row['due_date']];
            } else {
                $status = $values['due_date'] > date('Y-m-d') ? 'scheduled' : 'unpaid';
                $database->execute(
                    'UPDATE bills SET name = :name, category = :category, due_date = :due_date, '
                    . 'notes = :notes, status = :status WHERE owner_id = :owner_id AND id = :bill_id',
                    $parameters + $values + ['status' => $status]
                );
                $after = ['status' => $status, 'due_date' => $values['due_date']];
            }
            RecordChangeAudit::append($database, $ownerId, 'bill', $billId, $values === null ? 'cancelled' : 'corrected', $before, $after);
            return $this->findByOwnerAndId($ownerId, $billId)
                ?? throw new RuntimeException('The changed bill could not be loaded.');
        });
    }

    /**
     * @return list<BillSeries>
     */
    public function findSeries(string $ownerId): array
    {
        return array_map(
            $this->hydrateSeries(...),
            $this->database->fetchAll(
                'SELECT * FROM bill_series WHERE owner_id = :owner_id '
                . 'ORDER BY status, next_due_date, id',
                ['owner_id' => $ownerId]
            )
        );
    }

    /**
     * @return list<array{id: string, name: string, account_type: string, identifier_masked: ?string}>
     */
    public function findPaymentAccounts(string $ownerId): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => (string) $row['id'],
                'name' => (string) $row['name'],
                'account_type' => (string) $row['account_type'],
                'identifier_masked' => $row['identifier_masked'] === null
                    ? null
                    : (string) $row['identifier_masked'],
            ],
            $this->database->fetchAll(
                'SELECT id, name, account_type, identifier_masked FROM accounts '
                . 'WHERE owner_id = :owner_id AND status = :status ORDER BY name, id',
                ['owner_id' => $ownerId, 'status' => 'active']
            )
        );
    }

    /**
     * @param array{name: string, category: string, due_date: string, notes: ?string} $bill
     */
    public function createOneTime(string $ownerId, array $bill): Bill
    {
        $status = $bill['due_date'] > date('Y-m-d') ? 'scheduled' : 'unpaid';
        $this->database->execute(
            'INSERT INTO bills '
            . '(owner_id, series_id, name, category, recurrence, status, due_date, notes) '
            . 'VALUES (:owner_id, NULL, :name, :category, :recurrence, :status, :due_date, :notes)',
            [
                'owner_id' => $ownerId,
                'name' => $bill['name'],
                'category' => $bill['category'],
                'recurrence' => 'one_time',
                'status' => $status,
                'due_date' => $bill['due_date'],
                'notes' => $bill['notes'],
            ]
        );

        return $this->findInsertedBill($ownerId);
    }

    /**
     * @param array{
     *     name: string,
     *     category: string,
     *     recurrence: string,
     *     anchor_due_date: string,
     *     anchor_day: int,
     *     notes: ?string
     * } $series
     */
    public function createSeries(string $ownerId, array $series): BillSeries
    {
        $this->database->execute(
            'INSERT INTO bill_series '
            . '(owner_id, name, category, recurrence, status, anchor_due_date, anchor_day, next_due_date, notes) '
            . 'VALUES (:owner_id, :name, :category, :recurrence, :status, :anchor_due_date, :anchor_day, '
            . ':next_due_date, :notes)',
            [
                'owner_id' => $ownerId,
                'name' => $series['name'],
                'category' => $series['category'],
                'recurrence' => $series['recurrence'],
                'status' => 'active',
                'anchor_due_date' => $series['anchor_due_date'],
                'anchor_day' => $series['anchor_day'],
                'next_due_date' => $series['anchor_due_date'],
                'notes' => $series['notes'],
            ]
        );

        return $this->findInsertedSeries($ownerId);
    }

    public function approveNextOccurrence(string $ownerId, string $seriesId, string $expectedDueDate): Bill
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $seriesId, $expectedDueDate): Bill {
                $row = $database->fetchOne(
                    'SELECT * FROM bill_series WHERE owner_id = :owner_id AND id = :series_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'series_id' => $seriesId]
                );

                if ($row === null) {
                    throw new HttpException(404, 'The bill series was not found.');
                }

                $series = $this->hydrateSeries($row);

                if ($series->status !== 'active') {
                    throw new BillConflictException('status', 'Only an active series can create an occurrence.');
                }

                if ($series->nextDueDate !== $expectedDueDate) {
                    throw new BillConflictException(
                        'expected_due_date',
                        'The next due date changed. Review the series before approving an occurrence.'
                    );
                }

                $billStatus = $expectedDueDate > date('Y-m-d') ? 'scheduled' : 'unpaid';
                $database->execute(
                    'INSERT INTO bills '
                    . '(owner_id, series_id, name, category, recurrence, status, due_date, original_due_date, notes) '
                    . 'VALUES (:owner_id, :series_id, :name, :category, :recurrence, :status, :due_date, :original_due_date, :notes)',
                    [
                        'owner_id' => $ownerId,
                        'series_id' => $series->id,
                        'name' => $series->name,
                        'category' => $series->category,
                        'recurrence' => $series->recurrence,
                        'status' => $billStatus,
                        'due_date' => $expectedDueDate,
                        'original_due_date' => $expectedDueDate,
                        'notes' => $series->notes,
                    ]
                );

                $advanced = $series->afterApproval();
                $update = $database->execute(
                    'UPDATE bill_series SET next_due_date = :next_due_date '
                    . 'WHERE owner_id = :owner_id AND id = :series_id AND next_due_date = :expected_due_date',
                    [
                        'next_due_date' => $advanced->nextDueDate,
                        'owner_id' => $ownerId,
                        'series_id' => $seriesId,
                        'expected_due_date' => $expectedDueDate,
                    ]
                );

                if ($update->rowCount() !== 1) {
                    throw new BillConflictException(
                        'expected_due_date',
                        'The next due date changed. Review the series before approving an occurrence.'
                    );
                }

                $created = $database->fetchOne(
                    'SELECT b.*, NULL AS settlement_notes FROM bills AS b '
                    . 'WHERE b.owner_id = :owner_id AND b.series_id = :series_id AND b.due_date = :due_date',
                    ['owner_id' => $ownerId, 'series_id' => $seriesId, 'due_date' => $expectedDueDate]
                );

                if ($created === null) {
                    throw new RuntimeException('The approved bill occurrence could not be loaded.');
                }

                return $this->hydrateBill($created);
            }
        );
    }

    /**
     * @param array{name: string, category: string, recurrence: string, next_due_date: string, notes: ?string} $values
     */
    public function updateSeries(string $ownerId, string $seriesId, array $values): BillSeries
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $seriesId, $values): BillSeries {
                $currentRow = $database->fetchOne(
                    'SELECT * FROM bill_series WHERE owner_id = :owner_id AND id = :series_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'series_id' => $seriesId]
                );

                if ($currentRow === null) {
                    throw new HttpException(404, 'The bill series was not found.');
                }

                $current = $this->hydrateSeries($currentRow);
                $updated = new BillSeries(
                    $current->id,
                    $current->ownerId,
                    $values['name'],
                    $values['category'],
                    $values['recurrence'],
                    $current->status,
                    $current->anchorDueDate,
                    $current->anchorDay,
                    $values['next_due_date'],
                    $values['notes']
                );
                $database->execute(
                    'UPDATE bill_series SET name = :name, category = :category, recurrence = :recurrence, '
                    . 'next_due_date = :next_due_date, notes = :notes '
                    . 'WHERE owner_id = :owner_id AND id = :series_id',
                    [
                        'name' => $updated->name,
                        'category' => $updated->category,
                        'recurrence' => $updated->recurrence,
                        'next_due_date' => $updated->nextDueDate,
                        'notes' => $updated->notes,
                        'owner_id' => $ownerId,
                        'series_id' => $seriesId,
                    ]
                );

                return $updated;
            }
        );
    }

    public function setSeriesStatus(string $ownerId, string $seriesId, string $status): BillSeries
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $seriesId, $status): BillSeries {
                $row = $database->fetchOne(
                    'SELECT * FROM bill_series WHERE owner_id = :owner_id AND id = :series_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'series_id' => $seriesId]
                );

                if ($row === null) {
                    throw new HttpException(404, 'The bill series was not found.');
                }

                $series = $this->hydrateSeries($row)->withStatus($status);
                $database->execute(
                    'UPDATE bill_series SET status = :status WHERE owner_id = :owner_id AND id = :series_id',
                    ['status' => $status, 'owner_id' => $ownerId, 'series_id' => $seriesId]
                );

                return $series;
            }
        );
    }

    /**
     * @param array{
     *     actual_amount: string,
     *     paid_date: string,
     *     payment_account_id: ?string,
     *     payment_method: ?string,
     *     notes: ?string
     * } $settlement
     */
    public function settle(string $ownerId, string $billId, array $settlement): Bill
    {
        return $this->database->transaction(
            function (Database $database) use ($ownerId, $billId, $settlement): Bill {
                $row = $database->fetchOne(
                    'SELECT b.*, NULL AS settlement_notes FROM bills AS b '
                    . 'WHERE b.owner_id = :owner_id AND b.id = :bill_id FOR UPDATE',
                    ['owner_id' => $ownerId, 'bill_id' => $billId]
                );

                if ($row === null) {
                    throw new HttpException(404, 'The bill was not found.');
                }

                $bill = $this->hydrateBill($row);

                if ($bill->status === 'paid') {
                    throw new BillConflictException('status', 'This bill has already been settled.');
                }
                if ($bill->status === 'cancelled') {
                    throw new BillConflictException('status', 'A cancelled bill cannot be settled.');
                }

                $accountId = $settlement['payment_account_id'];

                if ($accountId !== null) {
                    $account = $database->fetchOne(
                        'SELECT id FROM accounts WHERE owner_id = :owner_id AND id = :account_id AND status = :active_status FOR UPDATE',
                        ['owner_id' => $ownerId, 'account_id' => $accountId, 'active_status' => 'active']
                    );

                    if ($account === null) {
                        throw new HttpException(404, 'The payment account was not found.');
                    }
                }

                $database->execute(
                    'INSERT INTO transactions '
                    . '(owner_id, transaction_type, status, amount, date, category, account_id, source_name, notes) '
                    . 'VALUES (:owner_id, :transaction_type, :status, :amount, :date, :category, :account_id, '
                    . ':source_name, :notes)',
                    [
                        'owner_id' => $ownerId,
                        'transaction_type' => 'expense',
                        'status' => 'posted',
                        'amount' => $settlement['actual_amount'],
                        'date' => $settlement['paid_date'],
                        'category' => $bill->category,
                        'account_id' => $accountId,
                        'source_name' => 'Bill settlement',
                        'notes' => $settlement['notes'],
                    ]
                );
                $transactionRow = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');

                if ($transactionRow === null) {
                    throw new RuntimeException('The bill settlement transaction could not be identified.');
                }

                $updatedBill = $bill->settle(
                    $settlement['actual_amount'],
                    $settlement['paid_date'],
                    $accountId,
                    $settlement['payment_method'],
                    (string) $transactionRow['id'],
                    $settlement['notes']
                );
                $update = $database->execute(
                    'UPDATE bills SET status = :status, paid_date = :paid_date, actual_amount = :actual_amount, '
                    . 'payment_account_id = :payment_account_id, payment_method = :payment_method, '
                    . 'transaction_id = :transaction_id '
                    . 'WHERE owner_id = :owner_id AND id = :bill_id AND status <> :paid_status',
                    [
                        'status' => $updatedBill->status,
                        'paid_date' => $updatedBill->paidDate,
                        'actual_amount' => $updatedBill->actualAmount,
                        'payment_account_id' => $updatedBill->paymentAccountId,
                        'payment_method' => $updatedBill->paymentMethod,
                        'transaction_id' => $updatedBill->transactionId,
                        'owner_id' => $ownerId,
                        'bill_id' => $billId,
                        'paid_status' => 'paid',
                    ]
                );

                if ($update->rowCount() !== 1) {
                    throw new BillConflictException('status', 'This bill has already been settled.');
                }

                RentalBillSettlement::sync(
                    $database,
                    $ownerId,
                    $billId,
                    $settlement['actual_amount'],
                    $settlement['paid_date'],
                    (string) $transactionRow['id']
                );

                $savedBill = $this->findByOwnerAndId($ownerId, $billId);

                if ($savedBill === null) {
                    throw new RuntimeException('The settled bill could not be loaded.');
                }

                return $savedBill;
            }
        );
    }

    private function findInsertedBill(string $ownerId): Bill
    {
        $row = $this->database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null) {
            throw new RuntimeException('The created bill could not be identified.');
        }

        $bill = $this->findByOwnerAndId($ownerId, (string) $row['id']);

        if ($bill === null) {
            throw new RuntimeException('The created bill could not be loaded.');
        }

        return $bill;
    }

    private function findInsertedSeries(string $ownerId): BillSeries
    {
        $row = $this->database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null) {
            throw new RuntimeException('The created bill series could not be identified.');
        }

        $seriesRow = $this->database->fetchOne(
            'SELECT * FROM bill_series WHERE owner_id = :owner_id AND id = :series_id',
            ['owner_id' => $ownerId, 'series_id' => $row['id']]
        );

        if ($seriesRow === null) {
            throw new RuntimeException('The created bill series could not be loaded.');
        }

        return $this->hydrateSeries($seriesRow);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateBill(array $row): Bill
    {
        return new Bill(
            (string) $row['id'],
            (string) $row['owner_id'],
            $row['series_id'] === null ? null : (string) $row['series_id'],
            (string) $row['name'],
            (string) $row['category'],
            (string) $row['recurrence'],
            (string) $row['status'],
            (string) $row['due_date'],
            $row['paid_date'] === null ? null : (string) $row['paid_date'],
            $row['actual_amount'] === null ? null : (string) $row['actual_amount'],
            $row['payment_account_id'] === null ? null : (string) $row['payment_account_id'],
            $row['payment_method'] === null ? null : (string) $row['payment_method'],
            $row['transaction_id'] === null ? null : (string) $row['transaction_id'],
            $row['notes'] === null ? null : (string) $row['notes'],
            $row['settlement_notes'] === null ? null : (string) $row['settlement_notes'],
            (bool) ($row['changeable'] ?? false)
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateSeries(array $row): BillSeries
    {
        return new BillSeries(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['name'],
            (string) $row['category'],
            (string) $row['recurrence'],
            (string) $row['status'],
            (string) $row['anchor_due_date'],
            (int) $row['anchor_day'],
            (string) $row['next_due_date'],
            $row['notes'] === null ? null : (string) $row['notes']
        );
    }
}
