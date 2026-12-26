<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\GoalRepository;

class GoalService
{
    public function __construct(private readonly GoalRepository $repository)
    {
    }

    /** @return list<Goal> */
    public function findAll(string $ownerId): array
    {
        return $this->repository->findAllByOwner(GoalValidation::id($ownerId, 'owner_id'));
    }

    /** @param array<string, mixed> $input */
    public function create(string $ownerId, array $input): Goal
    {
        GoalValidation::id($ownerId, 'owner_id');
        $this->allowed($input, ['name', 'target_amount', 'target_date']);
        return $this->repository->create(
            $ownerId,
            GoalValidation::name($input['name'] ?? null),
            GoalValidation::amount($input['target_amount'] ?? null, 'target_amount'),
            GoalValidation::date($input['target_date'] ?? null, 'target_date')
        );
    }

    /** @param array<string, mixed> $input */
    public function update(string $ownerId, string $goalId, array $input): Goal
    {
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($goalId, 'id');
        $this->allowed($input, ['name', 'target_amount', 'target_date']);
        return $this->repository->update(
            $ownerId,
            $goalId,
            GoalValidation::name($input['name'] ?? null),
            GoalValidation::amount($input['target_amount'] ?? null, 'target_amount'),
            GoalValidation::date($input['target_date'] ?? null, 'target_date')
        );
    }

    /** @param array<string, mixed> $input */
    public function addEntry(string $ownerId, string $goalId, array $input): GoalProgressEntry
    {
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($goalId, 'id');
        $this->allowed($input, ['date', 'amount', 'transaction_id']);
        $transaction = $input['transaction_id'] ?? null;
        return $this->repository->addEntry(
            $ownerId,
            $goalId,
            GoalValidation::date($input['date'] ?? null, 'date'),
            GoalValidation::amount($input['amount'] ?? null, 'amount'),
            $transaction === null || $transaction === '' ? null : GoalValidation::id($transaction, 'transaction_id')
        );
    }

    /** @param array<string, mixed> $input
     *  @return array<string, mixed>
     */
    public function correctEntry(string $ownerId, string $entryId, array $input): array
    {
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($entryId, 'id');
        $this->allowed($input, ['date', 'amount']);
        return $this->repository->correctEntry(
            $ownerId,
            $entryId,
            GoalValidation::date($input['date'] ?? null, 'date'),
            GoalValidation::amount($input['amount'] ?? null, 'amount')
        );
    }

    /** @return array<string, mixed> */
    public function deleteEntry(string $ownerId, string $entryId, array $input): array
    {
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($entryId, 'id');
        $this->allowed($input, []);
        return $this->repository->deleteEntry($ownerId, $entryId);
    }

    public function archive(string $ownerId, string $goalId, array $input): Goal
    {
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($goalId, 'id');
        $this->allowed($input, []);
        return $this->repository->archive($ownerId, $goalId);
    }

    /** @param array<string, mixed> $input
     *  @param list<string> $allowed
     */
    private function allowed(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new GoalValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }
}
