<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionChange;
use FinTrack\Support\HttpException;
use RuntimeException;

class ContributionRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return list<Contribution> */
    public function findAll(string $ownerId): array
    {
        return array_map(
            $this->hydrate(...),
            $this->database->fetchAll('SELECT * FROM contributions WHERE owner_id = :owner ORDER BY date DESC, id DESC', ['owner' => $ownerId])
        );
    }

    /** @param array<string, mixed> $details */
    public function create(string $ownerId, array $details, ?string $accountId, ?string $transactionId): Contribution
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $details, $accountId, $transactionId): Contribution {
            $origin = $transactionId === null ? 'created' : 'linked';
            if ($transactionId === null) {
                if ($accountId !== null) {
                    $this->requireActiveAccount($database, $ownerId, $accountId);
                }
                $database->execute(
                    'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category, account_id) '
                    . 'VALUES (:owner, :type, :status, :amount, :date, :category, :account)',
                    [
                        'owner' => $ownerId, 'type' => 'expense', 'status' => 'posted',
                        'amount' => $details['amount'], 'date' => $details['date'],
                        'category' => $this->transactionCategory($details['category']), 'account' => $accountId,
                    ]
                );
                $transactionId = $this->lastId($database);
            } else {
                $transaction = $this->lockTransaction($database, $ownerId, $transactionId);
                if ($transaction['transaction_type'] !== 'expense' || $transaction['status'] !== 'posted'
                    || (string) $transaction['amount'] !== $details['amount'] || $transaction['date'] !== $details['date']) {
                    throw new HttpException(409, 'The existing expense must be posted and match the amount and date.');
                }
                if ($database->fetchOne(
                    'SELECT id FROM contributions WHERE owner_id = :owner AND transaction_id = :transaction',
                    ['owner' => $ownerId, 'transaction' => $transactionId]
                ) !== null) {
                    throw new HttpException(409, 'The expense is already linked to a contribution.');
                }
                $accountId = $transaction['account_id'] === null ? null : (string) $transaction['account_id'];
            }
            $database->execute(
                'INSERT INTO contributions (owner_id, category, amount, date, account_id, transaction_id, movement_origin, payment_method, recipient, notes) '
                . 'VALUES (:owner, :category, :amount, :date, :account, :transaction, :origin, :method, :recipient, :notes)',
                [
                    'owner' => $ownerId, 'category' => $details['category'], 'amount' => $details['amount'],
                    'date' => $details['date'], 'account' => $accountId, 'transaction' => $transactionId,
                    'origin' => $origin, 'method' => $details['payment_method'],
                    'recipient' => $details['recipient'], 'notes' => $details['notes'],
                ]
            );
            return new Contribution(
                $this->lastId($database),
                $ownerId,
                $details['category'],
                $details['amount'],
                $details['date'],
                $accountId,
                $transactionId,
                $origin,
                $details['payment_method'],
                $details['recipient'],
                $details['notes']
            );
        });
    }

    /** @param array<string, mixed> $values
     *  @return array<string, mixed>
     */
    public function correct(string $ownerId, string $id, array $values): array
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $id, $values): array {
            $before = $this->lockContribution($database, $ownerId, $id);
            $transaction = $this->lockTransaction($database, $ownerId, $before->transactionId);
            $this->assertConsistentMovement($before, $transaction);
            $account = $values['account_specified'] ? $values['account_id'] : $before->accountId;
            $cashChanged = $values['amount'] !== $before->amount || $values['date'] !== $before->date || $account !== $before->accountId;
            $classificationChanged = $values['category'] !== $before->category;
            if ($before->movementOrigin === 'linked' && $cashChanged) {
                throw new HttpException(409, 'The existing linked expense is preserved; its amount, date, and account cannot be changed here.');
            }
            if ($before->movementOrigin === 'created' && ($cashChanged || $classificationChanged)) {
                $this->assertUnshared($database, $ownerId, $before->transactionId);
                if ($account !== null && $account !== $before->accountId) {
                    $this->requireActiveAccount($database, $ownerId, $account);
                }
                $database->execute(
                    'UPDATE transactions SET amount = :amount, date = :date, category = :category, account_id = :account '
                    . 'WHERE owner_id = :owner AND id = :id',
                    [
                        'amount' => $values['amount'], 'date' => $values['date'],
                        'category' => $this->transactionCategory($values['category']), 'account' => $account,
                        'owner' => $ownerId, 'id' => $before->transactionId,
                    ]
                );
            }
            $database->execute(
                'UPDATE contributions SET category = :category, amount = :amount, date = :date, account_id = :account, '
                . 'payment_method = :method, recipient = :recipient, notes = :notes WHERE owner_id = :owner AND id = :id',
                [
                    'category' => $values['category'], 'amount' => $values['amount'], 'date' => $values['date'],
                    'account' => $account, 'method' => $values['payment_method'], 'recipient' => $values['recipient'],
                    'notes' => $values['notes'], 'owner' => $ownerId, 'id' => $id,
                ]
            );
            $after = new Contribution(
                $id,
                $ownerId,
                $values['category'],
                $values['amount'],
                $values['date'],
                $account,
                $before->transactionId,
                $before->movementOrigin,
                $values['payment_method'],
                $values['recipient'],
                $values['notes']
            );
            $this->audit($database, $before, $after, 'corrected');
            return ContributionChange::correction($before, $after);
        });
    }

    /** @return array<string, mixed> */
    public function delete(string $ownerId, string $id): array
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $id): array {
            $before = $this->lockContribution($database, $ownerId, $id);
            $transaction = $this->lockTransaction($database, $ownerId, $before->transactionId);
            if ($before->movementOrigin === 'created') {
                $this->assertConsistentMovement($before, $transaction);
                $this->assertUnshared($database, $ownerId, $before->transactionId);
                $database->execute(
                    'UPDATE transactions SET status = :status WHERE owner_id = :owner AND id = :id',
                    ['status' => 'void', 'owner' => $ownerId, 'id' => $before->transactionId]
                );
            }
            $this->audit($database, $before, null, 'deleted');
            $database->execute('DELETE FROM contributions WHERE owner_id = :owner AND id = :id', ['owner' => $ownerId, 'id' => $id]);
            return ContributionChange::deletion($before);
        });
    }

    private function lockContribution(Database $database, string $ownerId, string $id): Contribution
    {
        $row = $database->fetchOne('SELECT * FROM contributions WHERE owner_id = :owner AND id = :id FOR UPDATE', ['owner' => $ownerId, 'id' => $id]);
        if ($row === null) {
            throw new HttpException(404, 'The contribution was not found.');
        }
        return $this->hydrate($row);
    }

    /** @return array<string, mixed> */
    private function lockTransaction(Database $database, string $ownerId, string $id): array
    {
        $row = $database->fetchOne('SELECT * FROM transactions WHERE owner_id = :owner AND id = :id FOR UPDATE', ['owner' => $ownerId, 'id' => $id]);
        if ($row === null) {
            throw new HttpException(404, 'The expense was not found.');
        }
        return $row;
    }

    /** @param array<string, mixed> $transaction */
    private function assertConsistentMovement(Contribution $contribution, array $transaction): void
    {
        $account = $transaction['account_id'] === null ? null : (string) $transaction['account_id'];
        if ($transaction['transaction_type'] !== 'expense' || $transaction['status'] !== 'posted'
            || (string) $transaction['amount'] !== $contribution->amount || $transaction['date'] !== $contribution->date
            || $account !== $contribution->accountId) {
            throw new HttpException(409, 'The linked expense has changed; reconcile it before modifying this contribution.');
        }
    }

    private function assertUnshared(Database $database, string $ownerId, string $transactionId): void
    {
        foreach (['income_records', 'bills', 'rental_charges', 'rental_deposits', 'rental_movements', 'rental_costs', 'goal_progress_entries'] as $table) {
            if ($database->fetchOne(
                'SELECT id FROM `' . $table . '` WHERE owner_id = :owner AND transaction_id = :transaction LIMIT 1',
                ['owner' => $ownerId, 'transaction' => $transactionId]
            ) !== null) {
                throw new HttpException(409, 'The contribution expense is linked to another record and cannot be changed here.');
            }
        }
    }

    private function requireActiveAccount(Database $database, string $ownerId, string $accountId): void
    {
        if ($database->fetchOne(
            'SELECT id FROM accounts WHERE owner_id = :owner AND id = :id AND status = :status FOR UPDATE',
            ['owner' => $ownerId, 'id' => $accountId, 'status' => 'active']
        ) === null) {
            throw new HttpException(404, 'The active account was not found.');
        }
    }

    private function audit(Database $database, Contribution $before, ?Contribution $after, string $action): void
    {
        $database->execute(
            'INSERT INTO contribution_audit (owner_id, contribution_id, action, before_financial, after_financial, created_at) '
            . 'VALUES (:owner, :record, :action, :before, :after, UTC_TIMESTAMP())',
            [
                'owner' => $before->ownerId, 'record' => $before->id, 'action' => $action,
                'before' => json_encode(ContributionChange::financial($before), JSON_THROW_ON_ERROR),
                'after' => $after === null ? null : json_encode(ContributionChange::financial($after), JSON_THROW_ON_ERROR),
            ]
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Contribution
    {
        return new Contribution(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['category'],
            (string) $row['amount'],
            (string) $row['date'],
            $row['account_id'] === null ? null : (string) $row['account_id'],
            (string) $row['transaction_id'],
            (string) $row['movement_origin'],
            $row['payment_method'] === null ? null : (string) $row['payment_method'],
            $row['recipient'] === null ? null : (string) $row['recipient'],
            $row['notes'] === null ? null : (string) $row['notes']
        );
    }

    private function transactionCategory(string $category): string
    {
        return 'Giving: ' . $category;
    }

    private function lastId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');
        if ($row === null || (!is_string($row['id']) && !is_int($row['id']))) {
            throw new RuntimeException('The newly created contribution record ID is unavailable.');
        }
        return (string) $row['id'];
    }
}
