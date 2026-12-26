<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\Money;
use RuntimeException;

final class RentalBillSettlement
{
    public static function sync(
        Database $database,
        string $ownerId,
        string $billId,
        string $amount,
        string $paidDate,
        string $transactionId
    ): void {
        if (!$database->isInTransaction()) {
            throw new RuntimeException('Rental bill synchronization requires the settlement transaction.');
        }
        $cost = $database->fetchOne(
            'SELECT id, property_id, amount, paid_date FROM rental_costs '
            . 'WHERE owner_id = :owner_id AND bill_id = :bill_id FOR UPDATE',
            ['owner_id' => $ownerId, 'bill_id' => $billId]
        );
        if ($cost === null) {
            return;
        }
        if ($cost['paid_date'] !== null) {
            throw new BillConflictException('status', 'The linked rental cost has already been paid.');
        }
        $allocations = $database->fetchAll(
            'SELECT amount FROM rental_cost_allocations '
            . 'WHERE owner_id = :owner_id AND cost_id = :cost_id FOR UPDATE',
            ['owner_id' => $ownerId, 'cost_id' => (string) $cost['id']]
        );
        $allocated = Money::fromIdr('0');
        foreach ($allocations as $allocation) {
            $allocated = $allocated->add(Money::fromIdr((string) $allocation['amount']));
        }
        if (str_starts_with((string) Money::fromIdr($amount)->subtract($allocated), '-')) {
            throw new BillConflictException('actual_amount', 'The settlement cannot be less than the rental allocations.');
        }
        $database->execute(
            'INSERT INTO rental_movements '
            . '(owner_id, property_id, kind, amount, movement_date, income_record_id, transaction_id) '
            . 'VALUES (:owner_id, :property_id, :kind, :amount, :date, NULL, :transaction_id)',
            [
                'owner_id' => $ownerId, 'property_id' => (string) $cost['property_id'], 'kind' => 'cost',
                'amount' => $amount, 'date' => $paidDate, 'transaction_id' => $transactionId,
            ]
        );
        $movement = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');
        if ($movement === null) {
            throw new RuntimeException('The rental cost movement could not be identified.');
        }
        $updated = $database->execute(
            'UPDATE rental_costs SET amount = :amount, paid_date = :paid_date, movement_id = :movement_id, transaction_id = :transaction_id '
            . 'WHERE owner_id = :owner_id AND id = :id AND bill_id = :bill_id AND paid_date IS NULL',
            [
                'amount' => $amount, 'paid_date' => $paidDate, 'movement_id' => (string) $movement['id'], 'transaction_id' => $transactionId,
                'owner_id' => $ownerId, 'id' => (string) $cost['id'], 'bill_id' => $billId,
            ]
        );
        if ($updated->rowCount() !== 1) {
            throw new BillConflictException('status', 'The linked rental cost changed during settlement.');
        }
    }
}
