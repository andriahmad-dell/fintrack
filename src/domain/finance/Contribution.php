<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

final readonly class Contribution
{
    public string $amount;
    public ?string $paymentMethod;
    public ?string $recipient;
    public ?string $notes;

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $category,
        string $amount,
        public string $date,
        public ?string $accountId,
        public string $transactionId,
        public string $movementOrigin,
        ?string $paymentMethod = null,
        ?string $recipient = null,
        ?string $notes = null
    ) {
        ContributionValidation::id($id, 'id');
        ContributionValidation::id($ownerId, 'owner_id');
        ContributionValidation::category($category);
        $this->amount = ContributionValidation::amount($amount);
        ContributionValidation::date($date);
        if ($accountId !== null) {
            ContributionValidation::id($accountId, 'account_id');
        }
        ContributionValidation::id($transactionId, 'transaction_id');
        if (!in_array($movementOrigin, ['created', 'linked'], true)) {
            throw new ContributionValidationException('movement_origin', 'The movement origin is invalid.');
        }
        $this->paymentMethod = ContributionValidation::optionalText($paymentMethod, 'payment_method', 120);
        $this->recipient = ContributionValidation::optionalText($recipient, 'recipient', 200);
        $this->notes = ContributionValidation::optionalText($notes, 'notes', 4000);
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'category' => $this->category, 'amount' => $this->amount,
            'date' => $this->date, 'account_id' => $this->accountId, 'transaction_id' => $this->transactionId,
            'movement_origin' => $this->movementOrigin, 'payment_method' => $this->paymentMethod,
            'recipient' => $this->recipient, 'notes' => $this->notes,
        ];
    }
}
