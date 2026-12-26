<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\ContributionRepository;

class RecordCorrectionService
{
    public function __construct(private readonly ContributionRepository $repository)
    {
    }

    /** @param array<string, mixed> $input
     *  @return array<string, mixed>
     */
    public function correct(string $ownerId, string $id, array $input): array
    {
        ContributionValidation::id($ownerId, 'owner_id');
        ContributionValidation::id($id, 'id');
        ContributionValidation::keys($input, ['category', 'amount', 'date', 'account_id', 'unallocated', 'payment_method', 'recipient', 'notes']);
        $values = ContributionValidation::details($input);
        $account = $input['account_id'] ?? null;
        $unallocated = $input['unallocated'] ?? false;
        if (!is_bool($unallocated) || ($unallocated && $account !== null && $account !== '')) {
            throw new ContributionValidationException('account_id', 'Choose one account or unallocated.');
        }
        $values['account_specified'] = $unallocated || ($account !== null && $account !== '');
        $values['account_id'] = $account === null || $account === '' ? null : ContributionValidation::id($account, 'account_id');
        return $this->repository->correct($ownerId, $id, $values);
    }

    /** @return array<string, mixed> */
    public function delete(string $ownerId, string $id): array
    {
        return $this->repository->delete(
            ContributionValidation::id($ownerId, 'owner_id'),
            ContributionValidation::id($id, 'id')
        );
    }
}
