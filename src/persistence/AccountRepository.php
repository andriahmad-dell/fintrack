<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\AccountConflictException;
use FinTrack\Domain\Finance\BalanceSnapshot;
use FinTrack\Domain\Finance\Transaction;
use FinTrack\Support\HttpException;
use PDOException;
use RuntimeException;

class AccountRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<Account>
     */
    public function findAllAccounts(string $ownerId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id, owner_id, name, provider, account_type, identifier_masked, '
            . 'opening_balance, opening_date, status, seed_account_key '
            . 'FROM accounts WHERE owner_id = :owner_id ORDER BY status, name, id',
            ['owner_id' => $ownerId]
        );

        return array_map($this->hydrateAccount(...), $rows);
    }

    public function findAccountByOwnerAndId(string $ownerId, string $accountId): ?Account
    {
        $row = $this->database->fetchOne(
            'SELECT id, owner_id, name, provider, account_type, identifier_masked, '
            . 'opening_balance, opening_date, status, seed_account_key '
            . 'FROM accounts WHERE owner_id = :owner_id AND id = :account_id',
            ['owner_id' => $ownerId, 'account_id' => $accountId]
        );

        return $row === null ? null : $this->hydrateAccount($row);
    }

    /**
     * @param array{
     *     name: string,
     *     provider: ?string,
     *     account_type: string,
     *     identifier_masked: ?string,
     *     opening_balance: string,
     *     opening_date: string,
     *     status: string,
     *     seed_account_key: ?string
     * } $values
     */
    public function createAccount(string $ownerId, array $values): Account
    {
        try {
            return $this->database->transaction(function (Database $database) use ($ownerId, $values): Account {
                $database->execute(
                    'INSERT INTO accounts '
                    . '(owner_id, name, provider, account_type, identifier_masked, opening_balance, opening_date, status, seed_account_key) '
                    . 'VALUES (:owner_id, :name, :provider, :account_type, :identifier_masked, :opening_balance, :opening_date, :status, :seed_account_key)',
                    [
                        'owner_id' => $ownerId,
                        'name' => $values['name'],
                        'provider' => $values['provider'],
                        'account_type' => $values['account_type'],
                        'identifier_masked' => $values['identifier_masked'],
                        'opening_balance' => $values['opening_balance'],
                        'opening_date' => $values['opening_date'],
                        'status' => $values['status'],
                        'seed_account_key' => $values['seed_account_key'],
                    ]
                );
                $account = $this->findAccountByOwnerAndId($ownerId, $this->lastInsertedId($database));

                if ($account === null) {
                    throw new RuntimeException('The newly created account could not be loaded.');
                }

                return $account;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new AccountConflictException('seed_account_key', 'An account with this seed key already exists.');
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $updates
     */
    public function updateAccount(string $ownerId, string $accountId, array $updates): Account
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $accountId, $updates): Account {
            $existing = $database->fetchOne(
                'SELECT id, status, account_type, opening_balance, opening_date FROM accounts '
                . 'WHERE owner_id = :owner_id AND id = :account_id FOR UPDATE',
                ['owner_id' => $ownerId, 'account_id' => $accountId]
            );

            if ($existing === null) {
                throw new HttpException(404, 'The account was not found.');
            }

            $assignments = [];
            $params = ['owner_id' => $ownerId, 'account_id' => $accountId];

            foreach (['name', 'provider', 'account_type', 'identifier_masked', 'status'] as $column) {
                if (array_key_exists($column, $updates)) {
                    $assignments[] = $column . ' = :' . $column;
                    $params[$column] = $updates[$column];
                }
            }

            if ($assignments !== []) {
                $database->execute(
                    'UPDATE accounts SET ' . implode(', ', $assignments)
                    . ' WHERE owner_id = :owner_id AND id = :account_id',
                    $params
                );
            }

            $updated = $this->findAccountByOwnerAndId($ownerId, $accountId);

            if ($updated === null) {
                throw new HttpException(404, 'The account was not found.');
            }

            $before = [
                'status' => (string) $existing['status'], 'account_type' => (string) $existing['account_type'],
                'opening_balance' => (string) $existing['opening_balance'], 'opening_date' => (string) $existing['opening_date'],
            ];
            $after = [
                'status' => $updated->status, 'account_type' => $updated->accountType,
                'opening_balance' => $updated->openingBalance, 'opening_date' => $updated->openingDate,
            ];
            $action = $before['status'] !== $after['status']
                ? ($after['status'] === 'archived' ? 'archived' : 'reactivated') : 'corrected';
            RecordChangeAudit::append($database, $ownerId, 'account', $accountId, $action, $before, $after);

            return $updated;
        });
    }

    /**
     * @return list<Transaction>
     */
    public function findTransactionsByOwner(string $ownerId, ?string $accountId = null): array
    {
        if ($accountId !== null) {
            $rows = $this->database->fetchAll(
                'SELECT id, owner_id, transaction_type, status, amount, date, category, '
                . 'account_id, counter_account_id, budget_line_item_id, source_name, notes, '
                . 'seed_source_key, seed_payload_hash '
                . 'FROM transactions '
                . 'WHERE owner_id = :owner_id AND (account_id = :account_id OR counter_account_id = :counter_account_id) '
                . 'ORDER BY date DESC, id DESC',
                [
                    'owner_id' => $ownerId,
                    'account_id' => $accountId,
                    'counter_account_id' => $accountId,
                ]
            );
        } else {
            $rows = $this->database->fetchAll(
                'SELECT id, owner_id, transaction_type, status, amount, date, category, '
                . 'account_id, counter_account_id, budget_line_item_id, source_name, notes, '
                . 'seed_source_key, seed_payload_hash '
                . 'FROM transactions WHERE owner_id = :owner_id ORDER BY date DESC, id DESC',
                ['owner_id' => $ownerId]
            );
        }

        return array_map($this->hydrateTransaction(...), $rows);
    }

    /**
     * @param array{
     *     transaction_type: string,
     *     status: string,
     *     amount: string,
     *     date: string,
     *     category: string,
     *     account_id: ?string,
     *     counter_account_id: ?string,
     *     budget_line_item_id: ?string,
     *     source_name: ?string,
     *     notes: ?string
     * } $values
     */
    public function createTransaction(string $ownerId, array $values): Transaction
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $values): Transaction {
            if ($values['account_id'] !== null) {
                $account = $database->fetchOne(
                    'SELECT id FROM accounts WHERE owner_id = :owner_id AND id = :account_id AND status = :active_status FOR UPDATE',
                    ['owner_id' => $ownerId, 'account_id' => $values['account_id'], 'active_status' => 'active']
                );

                if ($account === null) {
                    throw new HttpException(422, 'Select an account that belongs to you.');
                }
            }

            if ($values['counter_account_id'] !== null) {
                $counter = $database->fetchOne(
                    'SELECT id FROM accounts WHERE owner_id = :owner_id AND id = :account_id AND status = :active_status FOR UPDATE',
                    ['owner_id' => $ownerId, 'account_id' => $values['counter_account_id'], 'active_status' => 'active']
                );

                if ($counter === null) {
                    throw new HttpException(422, 'Select a counter account that belongs to you.');
                }
            }

            if ($values['budget_line_item_id'] !== null) {
                $lineItem = $database->fetchOne(
                    'SELECT item.id FROM budget_line_items AS item '
                    . 'INNER JOIN monthly_budgets AS budget ON budget.owner_id = item.owner_id AND budget.id = item.budget_id '
                    . 'WHERE item.owner_id = :owner_id AND item.id = :id AND budget.status <> :archived_status '
                    . 'AND item.status = :active_status FOR UPDATE',
                    ['owner_id' => $ownerId, 'id' => $values['budget_line_item_id'],
                        'archived_status' => 'archived', 'active_status' => 'active']
                );

                if ($lineItem === null) {
                    throw new HttpException(422, 'Select an available budget line item that belongs to you.');
                }
            }

            $database->execute(
                'INSERT INTO transactions '
                . '(owner_id, transaction_type, status, amount, date, category, account_id, counter_account_id, '
                . 'budget_line_item_id, source_name, notes, seed_source_key, seed_payload_hash) '
                . 'VALUES (:owner_id, :transaction_type, :status, :amount, :date, :category, :account_id, :counter_account_id, '
                . ':budget_line_item_id, :source_name, :notes, NULL, NULL)',
                [
                    'owner_id' => $ownerId,
                    'transaction_type' => $values['transaction_type'],
                    'status' => $values['status'],
                    'amount' => $values['amount'],
                    'date' => $values['date'],
                    'category' => $values['category'],
                    'account_id' => $values['account_id'],
                    'counter_account_id' => $values['counter_account_id'],
                    'budget_line_item_id' => $values['budget_line_item_id'],
                    'source_name' => $values['source_name'],
                    'notes' => $values['notes'],
                ]
            );
            $id = $this->lastInsertedId($database);
            $row = $database->fetchOne(
                'SELECT id, owner_id, transaction_type, status, amount, date, category, '
                . 'account_id, counter_account_id, budget_line_item_id, source_name, notes, '
                . 'seed_source_key, seed_payload_hash '
                . 'FROM transactions WHERE owner_id = :owner_id AND id = :id',
                ['owner_id' => $ownerId, 'id' => $id]
            );

            if ($row === null) {
                throw new RuntimeException('The newly created transaction could not be loaded.');
            }

            return $this->hydrateTransaction($row);
        });
    }

    /**
     * @return list<BalanceSnapshot>
     */
    public function findSnapshotsByOwner(string $ownerId, ?string $accountId = null): array
    {
        if ($accountId !== null) {
            $rows = $this->database->fetchAll(
                'SELECT id, owner_id, account_id, snapshot_date, reported_balance, '
                . 'calculated_balance, difference, review_status, seed_source_key, seed_payload_hash '
                . 'FROM balance_snapshots WHERE owner_id = :owner_id AND account_id = :account_id '
                . 'ORDER BY snapshot_date DESC, id DESC',
                ['owner_id' => $ownerId, 'account_id' => $accountId]
            );
        } else {
            $rows = $this->database->fetchAll(
                'SELECT id, owner_id, account_id, snapshot_date, reported_balance, '
                . 'calculated_balance, difference, review_status, seed_source_key, seed_payload_hash '
                . 'FROM balance_snapshots WHERE owner_id = :owner_id '
                . 'ORDER BY snapshot_date DESC, id DESC',
                ['owner_id' => $ownerId]
            );
        }

        return array_map($this->hydrateSnapshot(...), $rows);
    }

    /**
     * Atomically computes reconciliation using confirmed anchors only and saves the snapshot.
     *
     * @param callable(Account, list<Transaction>, list<BalanceSnapshot>): array{
     *     calculated_balance: ?string,
     *     difference: ?string,
     *     review_status: string
     * } $reconciler
     */
    public function createSnapshot(
        string $ownerId,
        string $accountId,
        string $snapshotDate,
        string $reportedBalance,
        callable $reconciler
    ): BalanceSnapshot {
        try {
            return $this->database->transaction(
                function (Database $database) use ($ownerId, $accountId, $snapshotDate, $reportedBalance, $reconciler): BalanceSnapshot {
                    $accountRow = $database->fetchOne(
                        'SELECT id, owner_id, name, provider, account_type, identifier_masked, '
                        . 'opening_balance, opening_date, status, seed_account_key '
                        . 'FROM accounts WHERE owner_id = :owner_id AND id = :account_id FOR UPDATE',
                        ['owner_id' => $ownerId, 'account_id' => $accountId]
                    );

                    if ($accountRow === null) {
                        throw new HttpException(404, 'The account was not found.');
                    }

                    $account = $this->hydrateAccount($accountRow);
                    if ($account->status !== 'active') {
                        throw new HttpException(409, 'Archived accounts cannot receive new snapshots.');
                    }
                    $transactions = $this->findTransactionsByOwner($ownerId, $accountId);
                    $existingSnapshots = $this->findSnapshotsByOwner($ownerId, $accountId);
                    $reconciliation = $reconciler($account, $transactions, $existingSnapshots);

                    $database->execute(
                        'INSERT INTO balance_snapshots '
                        . '(owner_id, account_id, snapshot_date, reported_balance, calculated_balance, '
                        . 'difference, review_status, seed_source_key, seed_payload_hash) '
                        . 'VALUES (:owner_id, :account_id, :snapshot_date, :reported_balance, :calculated_balance, '
                        . ':difference, :review_status, NULL, NULL)',
                        [
                            'owner_id' => $ownerId,
                            'account_id' => $accountId,
                            'snapshot_date' => $snapshotDate,
                            'reported_balance' => $reportedBalance,
                            'calculated_balance' => $reconciliation['calculated_balance'],
                            'difference' => $reconciliation['difference'],
                            'review_status' => $reconciliation['review_status'],
                        ]
                    );
                    $id = $this->lastInsertedId($database);
                    $row = $database->fetchOne(
                        'SELECT id, owner_id, account_id, snapshot_date, reported_balance, '
                        . 'calculated_balance, difference, review_status, seed_source_key, seed_payload_hash '
                        . 'FROM balance_snapshots WHERE owner_id = :owner_id AND id = :id',
                        ['owner_id' => $ownerId, 'id' => $id]
                    );

                    if ($row === null) {
                        throw new RuntimeException('The newly created balance snapshot could not be loaded.');
                    }

                    return $this->hydrateSnapshot($row);
                }
            );
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new AccountConflictException('snapshot_date');
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAccount(array $row): Account
    {
        return new Account(
            id: (string) $row['id'],
            ownerId: (string) $row['owner_id'],
            name: (string) $row['name'],
            provider: $row['provider'] === null ? null : (string) $row['provider'],
            accountType: (string) $row['account_type'],
            identifierMasked: $row['identifier_masked'] === null ? null : (string) $row['identifier_masked'],
            openingBalance: (string) $row['opening_balance'],
            openingDate: (string) $row['opening_date'],
            status: (string) $row['status'],
            seedAccountKey: $row['seed_account_key'] === null ? null : (string) $row['seed_account_key']
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateTransaction(array $row): Transaction
    {
        return new Transaction(
            id: (string) $row['id'],
            ownerId: (string) $row['owner_id'],
            transactionType: (string) $row['transaction_type'],
            status: (string) $row['status'],
            amount: (string) $row['amount'],
            date: (string) $row['date'],
            category: (string) $row['category'],
            accountId: $row['account_id'] === null ? null : (string) $row['account_id'],
            counterAccountId: $row['counter_account_id'] === null ? null : (string) $row['counter_account_id'],
            budgetLineItemId: $row['budget_line_item_id'] === null ? null : (string) $row['budget_line_item_id'],
            sourceName: $row['source_name'] === null ? null : (string) $row['source_name'],
            notes: $row['notes'] === null ? null : (string) $row['notes'],
            seedSourceKey: $row['seed_source_key'] === null ? null : (string) $row['seed_source_key'],
            seedPayloadHash: $row['seed_payload_hash'] === null ? null : (string) $row['seed_payload_hash']
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateSnapshot(array $row): BalanceSnapshot
    {
        return new BalanceSnapshot(
            id: (string) $row['id'],
            ownerId: (string) $row['owner_id'],
            accountId: (string) $row['account_id'],
            snapshotDate: (string) $row['snapshot_date'],
            reportedBalance: (string) $row['reported_balance'],
            calculatedBalance: $row['calculated_balance'] === null ? null : (string) $row['calculated_balance'],
            difference: $row['difference'] === null ? null : (string) $row['difference'],
            reviewStatus: (string) $row['review_status'],
            seedSourceKey: $row['seed_source_key'] === null ? null : (string) $row['seed_source_key'],
            seedPayloadHash: $row['seed_payload_hash'] === null ? null : (string) $row['seed_payload_hash']
        );
    }

    private function lastInsertedId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null || (!is_string($row['id']) && !is_int($row['id']))) {
            throw new RuntimeException('The newly created identifier could not be loaded.');
        }

        return (string) $row['id'];
    }
}
