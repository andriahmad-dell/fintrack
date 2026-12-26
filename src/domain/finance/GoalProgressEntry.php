<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

final readonly class GoalProgressEntry
{
    public string $amount;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $goalId,
        public string $date,
        string $amount,
        public ?string $transactionId = null
    ) {
        GoalValidation::id($id, 'id');
        GoalValidation::id($ownerId, 'owner_id');
        GoalValidation::id($goalId, 'goal_id');
        GoalValidation::date($date, 'date');
        $this->amount = GoalValidation::amount($amount, 'amount');
        if ($transactionId !== null) {
            GoalValidation::id($transactionId, 'transaction_id');
        }
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'goal_id' => $this->goalId, 'date' => $this->date,
            'amount' => $this->amount, 'transaction_id' => $this->transactionId,
        ];
    }
}
