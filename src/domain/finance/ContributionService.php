<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\ContributionRepository;

class ContributionService
{
    public function __construct(private readonly ContributionRepository $repository)
    {
    }

    /** @return list<Contribution> */
    public function findAll(string $ownerId): array
    {
        return $this->repository->findAll(ContributionValidation::id($ownerId, 'owner_id'));
    }

    /** @param array<string, mixed> $input */
    public function create(string $ownerId, array $input): Contribution
    {
        ContributionValidation::id($ownerId, 'owner_id');
        ContributionValidation::keys($input, [
            'category', 'amount', 'date', 'account_id', 'unallocated', 'transaction_id',
            'payment_method', 'recipient', 'notes',
        ]);
        $details = ContributionValidation::details($input);
        $account = $input['account_id'] ?? null;
        $transaction = $input['transaction_id'] ?? null;
        $unallocated = $input['unallocated'] ?? false;
        if (!is_bool($unallocated)) {
            throw new ContributionValidationException('unallocated', 'Choose an account, unallocated, or an existing expense.');
        }
        $account = $account === null || $account === '' ? null : ContributionValidation::id($account, 'account_id');
        $transaction = $transaction === null || $transaction === '' ? null : ContributionValidation::id($transaction, 'transaction_id');
        if (($account !== null ? 1 : 0) + ($transaction !== null ? 1 : 0) + ($unallocated ? 1 : 0) !== 1) {
            throw new ContributionValidationException('account_id', 'Choose exactly one account, unallocated, or existing expense.');
        }
        return $this->repository->create($ownerId, $details, $account, $transaction);
    }
}
