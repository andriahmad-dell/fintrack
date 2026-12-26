<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class Transaction
{
    public const VALID_TYPES = [
        'income', 'expense', 'transfer', 'card_payment', 'rental_deposit_receipt', 'rental_deposit_refund',
    ];
    public const VALID_STATUSES = ['posted', 'void'];

    public string $id;
    public string $ownerId;
    public string $transactionType;
    public string $status;
    public string $amount;
    public string $date;
    public string $category;
    public ?string $accountId;
    public ?string $counterAccountId;
    public ?string $budgetLineItemId;
    public ?string $sourceName;
    public ?string $notes;
    public ?string $seedSourceKey;
    public ?string $seedPayloadHash;

    public function __construct(
        string $id,
        string $ownerId,
        string $transactionType,
        string $status,
        string $amount,
        string $date,
        string $category,
        ?string $accountId = null,
        ?string $counterAccountId = null,
        ?string $budgetLineItemId = null,
        ?string $sourceName = null,
        ?string $notes = null,
        ?string $seedSourceKey = null,
        ?string $seedPayloadHash = null
    ) {
        self::assertId($id, 'Transaction.id');
        self::assertId($ownerId, 'Transaction.owner_id');
        self::assertNullableId($accountId, 'Transaction.account_id');
        self::assertNullableId($counterAccountId, 'Transaction.counter_account_id');
        self::assertNullableId($budgetLineItemId, 'Transaction.budget_line_item_id');

        if (!in_array($transactionType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException('Transaction.transaction_type is invalid.');
        }

        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Transaction.status must be posted or void.');
        }

        try {
            $normalizedAmount = (string) Money::fromIdr($amount);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Transaction.amount must be a whole-IDR amount.');
        }

        if (str_starts_with($normalizedAmount, '-') || $normalizedAmount === '0') {
            throw new InvalidArgumentException('Transaction.amount must be a positive whole-IDR magnitude.');
        }

        self::assertDate($date, 'Transaction.date');

        $category = trim($category);
        self::assertRequiredText($category, 100, 'Transaction.category');
        self::assertNullableText($sourceName, 200, 'Transaction.source_name');
        self::assertNullableText($notes, null, 'Transaction.notes');

        if (in_array($transactionType, ['transfer', 'card_payment'], true)) {
            if ($accountId === null || $counterAccountId === null) {
                throw new InvalidArgumentException(
                    sprintf('Transaction.%s requires both account_id and counter_account_id.', $transactionType)
                );
            }

            if ($accountId === $counterAccountId) {
                throw new InvalidArgumentException('Transaction.account_id and counter_account_id must be distinct.');
            }
        } elseif ($counterAccountId !== null) {
            throw new InvalidArgumentException('Only transfer and card_payment transactions may set counter_account_id.');
        }

        self::assertSeedSourceKey($seedSourceKey, 'Transaction.seed_source_key');
        self::assertSeedPayloadHash($seedPayloadHash, 'Transaction.seed_payload_hash');

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->transactionType = $transactionType;
        $this->status = $status;
        $this->amount = $normalizedAmount;
        $this->date = $date;
        $this->category = $category;
        $this->accountId = $accountId;
        $this->counterAccountId = $counterAccountId;
        $this->budgetLineItemId = $budgetLineItemId;
        $this->sourceName = $sourceName;
        $this->notes = $notes;
        $this->seedSourceKey = $seedSourceKey;
        $this->seedPayloadHash = $seedPayloadHash;
    }

    public function countsAsIncome(): bool
    {
        return $this->status === 'posted' && $this->transactionType === 'income';
    }

    public function countsAsExpense(): bool
    {
        return $this->status === 'posted' && $this->transactionType === 'expense';
    }

    /**
     * Exact signed balance impact of this transaction on a given account ID.
     * Void transactions always have zero effect.
     */
    public function signedEffectForAccount(string $accountId): Money
    {
        $zero = Money::fromIdr('0');

        if ($this->status !== 'posted') {
            return $zero;
        }

        $magnitude = Money::fromIdr($this->amount);

        return match ($this->transactionType) {
            'income', 'rental_deposit_receipt' => $this->accountId === $accountId ? $magnitude : $zero,
            'expense', 'rental_deposit_refund' => $this->accountId === $accountId ? $zero->subtract($magnitude) : $zero,
            'transfer', 'card_payment' => $this->accountId === $accountId
                ? $zero->subtract($magnitude)
                : ($this->counterAccountId === $accountId ? $magnitude : $zero),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'transaction_type' => $this->transactionType,
            'status' => $this->status,
            'amount' => $this->amount,
            'date' => $this->date,
            'category' => $this->category,
            'account_id' => $this->accountId,
            'counter_account_id' => $this->counterAccountId,
            'budget_line_item_id' => $this->budgetLineItemId,
            'source_name' => $this->sourceName,
            'notes' => $this->notes,
            'counts_as_income' => $this->countsAsIncome(),
            'counts_as_expense' => $this->countsAsExpense(),
        ];
    }

    private static function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function assertNullableId(?string $id, string $field): void
    {
        if ($id !== null) {
            self::assertId($id, $field);
        }
    }

    private static function assertDate(string $date, string $field): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        ) {
            throw new InvalidArgumentException($field . ' must be a valid calendar date.');
        }
    }

    private static function assertRequiredText(string $value, int $maximumLength, string $field): void
    {
        $length = preg_match_all('/./us', $value);

        if (
            preg_match('//u', $value) !== 1
            || $value === ''
            || $length === false
            || $length > $maximumLength
        ) {
            throw new InvalidArgumentException(sprintf('%s is required and at most %d characters.', $field, $maximumLength));
        }
    }

    private static function assertNullableText(?string $value, ?int $maximumLength, string $field): void
    {
        if ($value === null) {
            return;
        }

        $length = preg_match_all('/./us', $value);

        if (
            preg_match('//u', $value) !== 1
            || ($maximumLength !== null && ($length === false || $length > $maximumLength))
        ) {
            throw new InvalidArgumentException($field . ' has an invalid length or encoding.');
        }
    }

    private static function assertSeedSourceKey(?string $value, string $field): void
    {
        if (
            $value !== null
            && ($value === '' || strlen($value) > 191 || preg_match('/\A[\x20-\x7E]+\z/', $value) !== 1)
        ) {
            throw new InvalidArgumentException($field . ' must be printable ASCII up to 191 characters.');
        }
    }

    private static function assertSeedPayloadHash(?string $value, string $field): void
    {
        if ($value !== null && preg_match('/\A[a-f0-9]{64}\z/', $value) !== 1) {
            throw new InvalidArgumentException($field . ' must be a 64-character lowercase SHA-256 hash.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
