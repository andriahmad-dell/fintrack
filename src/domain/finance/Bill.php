<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class Bill
{
    public string $id;
    public string $ownerId;
    public ?string $seriesId;
    public string $name;
    public string $category;
    public string $recurrence;
    public string $status;
    public string $dueDate;
    public ?string $paidDate;
    public ?string $actualAmount;
    public ?string $paymentAccountId;
    public ?string $paymentMethod;
    public ?string $transactionId;
    public ?string $notes;
    public ?string $settlementNotes;

    public function __construct(
        string $id,
        string $ownerId,
        ?string $seriesId,
        string $name,
        string $category,
        string $recurrence,
        string $status,
        string $dueDate,
        ?string $paidDate,
        ?string $actualAmount,
        ?string $paymentAccountId,
        ?string $paymentMethod,
        ?string $transactionId,
        ?string $notes,
        ?string $settlementNotes = null,
        public bool $changeable = false
    ) {
        self::assertId($id, 'Bill.id');
        self::assertId($ownerId, 'Bill.owner_id');
        self::assertNullableId($seriesId, 'Bill.series_id');
        self::assertText($name, 120, 'Bill.name');
        self::assertText($category, 100, 'Bill.category');
        self::assertDate($dueDate, 'Bill.due_date');

        if (!in_array($recurrence, ['one_time', 'monthly', 'quarterly', 'yearly'], true)) {
            throw new InvalidArgumentException('Bill.recurrence is invalid.');
        }

        if (($seriesId === null) !== ($recurrence === 'one_time')) {
            throw new InvalidArgumentException('Bill.series_id and Bill.recurrence are inconsistent.');
        }

        if (!in_array($status, ['scheduled', 'unpaid', 'paid', 'cancelled'], true)) {
            throw new InvalidArgumentException('Bill.status is invalid.');
        }

        if ($paidDate !== null) {
            self::assertDate($paidDate, 'Bill.paid_date');
        }

        self::assertNullableId($paymentAccountId, 'Bill.payment_account_id');
        self::assertNullableId($transactionId, 'Bill.transaction_id');
        self::assertNullableText($paymentMethod, 120, 'Bill.payment_method');
        self::assertNullableText($notes, null, 'Bill.notes');
        self::assertNullableText($settlementNotes, null, 'Transaction.notes');

        if ($actualAmount !== null) {
            try {
                $actualAmount = (string) Money::fromIdr($actualAmount);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('Bill.actual_amount must be a positive whole-IDR amount.');
            }

            if (str_starts_with($actualAmount, '-') || $actualAmount === '0') {
                throw new InvalidArgumentException('Bill.actual_amount must be positive.');
            }
        }

        if ($status === 'paid') {
            if ($paidDate === null || $actualAmount === null || $transactionId === null) {
                throw new InvalidArgumentException('A paid Bill requires its date, amount, and linked transaction.');
            }
        } elseif (
            $paidDate !== null
            || $actualAmount !== null
            || $paymentAccountId !== null
            || $paymentMethod !== null
            || $transactionId !== null
            || $settlementNotes !== null
        ) {
            throw new InvalidArgumentException('An unsettled Bill cannot contain settlement fields.');
        }

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->seriesId = $seriesId;
        $this->name = trim($name);
        $this->category = trim($category);
        $this->recurrence = $recurrence;
        $this->status = $status;
        $this->dueDate = $dueDate;
        $this->paidDate = $paidDate;
        $this->actualAmount = $actualAmount;
        $this->paymentAccountId = $paymentAccountId;
        $this->paymentMethod = $paymentMethod === null ? null : trim($paymentMethod);
        $this->transactionId = $transactionId;
        $this->notes = $notes;
        $this->settlementNotes = $settlementNotes;
    }

    public function statusOn(string $reviewDate): string
    {
        self::assertDate($reviewDate, 'review_date');

        if (in_array($this->status, ['paid', 'cancelled'], true)) {
            return $this->status;
        }

        if ($this->dueDate < $reviewDate) {
            return 'overdue';
        }

        return $this->status === 'scheduled' && $this->dueDate > $reviewDate
            ? 'scheduled'
            : 'unpaid';
    }

    public function settle(
        string $actualAmount,
        string $paidDate,
        ?string $paymentAccountId,
        ?string $paymentMethod,
        string $transactionId,
        ?string $settlementNotes
    ): self {
        if (in_array($this->status, ['paid', 'cancelled'], true)) {
            throw new InvalidArgumentException('A paid or cancelled Bill cannot be settled.');
        }

        return new self(
            $this->id,
            $this->ownerId,
            $this->seriesId,
            $this->name,
            $this->category,
            $this->recurrence,
            'paid',
            $this->dueDate,
            $paidDate,
            $actualAmount,
            $paymentAccountId,
            $paymentMethod,
            $transactionId,
            $this->notes,
            $settlementNotes
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'series_id' => $this->seriesId,
            'name' => $this->name,
            'category' => $this->category,
            'recurrence' => $this->recurrence,
            'status' => $this->status,
            'due_date' => $this->dueDate,
            'paid_date' => $this->paidDate,
            'actual_amount' => $this->actualAmount,
            'payment_account_id' => $this->paymentAccountId,
            'payment_method' => $this->paymentMethod,
            'transaction_id' => $this->transactionId,
            'notes' => $this->notes,
            'settlement_notes' => $this->settlementNotes,
        ];
    }

    private static function assertId(string $id, string $field): void
    {
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1 || self::compareDigits($id, '18446744073709551615') > 0) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function assertNullableId(?string $id, string $field): void
    {
        if ($id !== null) {
            self::assertId($id, $field);
        }
    }

    private static function assertText(string $value, int $maximumLength, string $field): void
    {
        $length = preg_match_all('/./us', $value);

        if (preg_match('//u', $value) !== 1 || trim($value) === '' || $length === false || $length > $maximumLength) {
            throw new InvalidArgumentException($field . ' is required and has an invalid length.');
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

    private static function assertDate(string $value, string $field): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            throw new InvalidArgumentException($field . ' must be a valid calendar date.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
