<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Domain\Finance\Goal;
use FinTrack\Domain\Finance\GoalProgressEntry;
use FinTrack\Support\HttpException;
use RuntimeException;

class GoalRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return list<Goal> */
    public function findAllByOwner(string $ownerId): array
    {
        return $this->database->transaction(function (Database $database) use ($ownerId): array {
            $goals = $database->fetchAll('SELECT * FROM goals WHERE owner_id = :owner_id ORDER BY id', ['owner_id' => $ownerId]);
            $rows = $database->fetchAll(
                'SELECT * FROM goal_progress_entries WHERE owner_id = :owner_id ORDER BY date, id',
                ['owner_id' => $ownerId]
            );
            $entries = [];
            foreach ($rows as $row) {
                $entry = $this->entry($row);
                $entries[$entry->goalId][] = $entry;
            }
            return array_map(fn (array $row): Goal => $this->goal($row, $entries[(string) $row['id']] ?? []), $goals);
        });
    }

    public function create(string $ownerId, string $name, string $targetAmount, string $targetDate): Goal
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $name, $targetAmount, $targetDate): Goal {
            $database->execute(
                'INSERT INTO goals (owner_id, name, target_amount, target_date, status) VALUES (:owner, :name, :amount, :date, :status)',
                ['owner' => $ownerId, 'name' => $name, 'amount' => $targetAmount, 'date' => $targetDate, 'status' => 'active']
            );
            return new Goal($this->lastId($database), $ownerId, $name, $targetAmount, $targetDate, 'active');
        });
    }

    public function update(string $ownerId, string $goalId, string $name, string $targetAmount, string $targetDate): Goal
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $goalId, $name, $targetAmount, $targetDate): Goal {
            $goal = $this->lockedGoal($database, $ownerId, $goalId);
            $database->execute(
                'UPDATE goals SET name = :name, target_amount = :amount, target_date = :date WHERE owner_id = :owner AND id = :id',
                ['name' => $name, 'amount' => $targetAmount, 'date' => $targetDate, 'owner' => $ownerId, 'id' => $goalId]
            );
            return new Goal($goalId, $ownerId, $name, $targetAmount, $targetDate, $goal->status, $goal->entries);
        });
    }

    public function archive(string $ownerId, string $goalId): Goal
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $goalId): Goal {
            $goal = $this->lockedGoal($database, $ownerId, $goalId);
            $database->execute(
                'UPDATE goals SET status = :status WHERE owner_id = :owner AND id = :id',
                ['status' => 'archived', 'owner' => $ownerId, 'id' => $goalId]
            );
            return new Goal($goalId, $ownerId, $goal->name, $goal->targetAmount, $goal->targetDate, 'archived', $goal->entries);
        });
    }

    public function addEntry(string $ownerId, string $goalId, string $date, string $amount, ?string $transactionId): GoalProgressEntry
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $goalId, $date, $amount, $transactionId): GoalProgressEntry {
            $this->lockedGoal($database, $ownerId, $goalId);
            if ($transactionId !== null && $database->fetchOne(
                'SELECT id FROM transactions WHERE owner_id = :owner AND id = :id',
                ['owner' => $ownerId, 'id' => $transactionId]
            ) === null) {
                throw new HttpException(404, 'The transaction was not found.');
            }
            $database->execute(
                'INSERT INTO goal_progress_entries (owner_id, goal_id, date, amount, transaction_id) '
                . 'VALUES (:owner, :goal, :date, :amount, :transaction)',
                ['owner' => $ownerId, 'goal' => $goalId, 'date' => $date, 'amount' => $amount, 'transaction' => $transactionId]
            );
            return new GoalProgressEntry($this->lastId($database), $ownerId, $goalId, $date, $amount, $transactionId);
        });
    }

    private function lockedGoal(Database $database, string $ownerId, string $goalId): Goal
    {
        $row = $database->fetchOne(
            'SELECT * FROM goals WHERE owner_id = :owner AND id = :id FOR UPDATE',
            ['owner' => $ownerId, 'id' => $goalId]
        );
        if ($row === null) {
            throw new HttpException(404, 'The goal was not found.');
        }
        $entries = $database->fetchAll(
            'SELECT * FROM goal_progress_entries WHERE owner_id = :owner AND goal_id = :id ORDER BY date, id',
            ['owner' => $ownerId, 'id' => $goalId]
        );
        return $this->goal($row, array_map($this->entry(...), $entries));
    }

    /** @param array<string, mixed> $row
     *  @param list<GoalProgressEntry> $entries
     */
    private function goal(array $row, array $entries): Goal
    {
        return new Goal(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['name'],
            (string) $row['target_amount'],
            (string) $row['target_date'],
            (string) $row['status'],
            $entries
        );
    }

    /** @param array<string, mixed> $row */
    private function entry(array $row): GoalProgressEntry
    {
        return new GoalProgressEntry(
            (string) $row['id'],
            (string) $row['owner_id'],
            (string) $row['goal_id'],
            (string) $row['date'],
            (string) $row['amount'],
            $row['transaction_id'] === null ? null : (string) $row['transaction_id']
        );
    }

    private function lastId(Database $database): string
    {
        $row = $database->fetchOne('SELECT LAST_INSERT_ID() AS id');
        if ($row === null || (!is_string($row['id']) && !is_int($row['id']))) {
            throw new RuntimeException('The newly created goal record ID is unavailable.');
        }
        return (string) $row['id'];
    }
}
