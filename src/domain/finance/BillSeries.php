<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class BillSeries
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $name,
        public string $category,
        public string $recurrence,
        public string $status,
        public string $anchorDueDate,
        public int $anchorDay,
        public string $nextDueDate,
        public ?string $notes
    ) {
        self::assertId($id, 'BillSeries.id');
        self::assertId($ownerId, 'BillSeries.owner_id');
        self::assertText($name, 120, 'BillSeries.name');
        self::assertText($category, 100, 'BillSeries.category');
        self::assertDate($anchorDueDate, 'BillSeries.anchor_due_date');
        self::assertDate($nextDueDate, 'BillSeries.next_due_date');
        self::assertNullableText($notes, 'BillSeries.notes');

        if (!in_array($recurrence, ['monthly', 'quarterly', 'yearly'], true)) {
            throw new InvalidArgumentException('BillSeries.recurrence is invalid.');
        }

        if (!in_array($status, ['active', 'paused', 'inactive'], true)) {
            throw new InvalidArgumentException('BillSeries.status is invalid.');
        }

        if ($anchorDay < 1 || $anchorDay > 31 || (int) substr($anchorDueDate, 8, 2) !== $anchorDay) {
            throw new InvalidArgumentException('BillSeries.anchor_day must match its original due-date day.');
        }

        if ($nextDueDate < $anchorDueDate) {
            throw new InvalidArgumentException('BillSeries.next_due_date cannot precede its anchor date.');
        }
    }

    public function nextDueDateAfterApproval(): string
    {
        if ($this->status !== 'active') {
            throw new InvalidArgumentException('Only an active BillSeries can create an occurrence.');
        }

        $months = match ($this->recurrence) {
            'monthly' => 1,
            'quarterly' => 3,
            'yearly' => 12,
        };
        $currentDate = DateTimeImmutable::createFromFormat('!Y-m-d', $this->nextDueDate);

        if (!$currentDate instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('BillSeries.next_due_date must be a valid calendar date.');
        }

        $targetMonth = $currentDate->modify('first day of this month')->modify('+' . $months . ' months');
        $day = min($this->anchorDay, (int) $targetMonth->format('t'));

        return $targetMonth->setDate(
            (int) $targetMonth->format('Y'),
            (int) $targetMonth->format('m'),
            $day
        )->format('Y-m-d');
    }

    public function afterApproval(): self
    {
        return new self(
            $this->id,
            $this->ownerId,
            $this->name,
            $this->category,
            $this->recurrence,
            $this->status,
            $this->anchorDueDate,
            $this->anchorDay,
            $this->nextDueDateAfterApproval(),
            $this->notes
        );
    }

    public function withStatus(string $status): self
    {
        return new self(
            $this->id,
            $this->ownerId,
            $this->name,
            $this->category,
            $this->recurrence,
            $status,
            $this->anchorDueDate,
            $this->anchorDay,
            $this->nextDueDate,
            $this->notes
        );
    }

    /**
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'recurrence' => $this->recurrence,
            'status' => $this->status,
            'anchor_due_date' => $this->anchorDueDate,
            'anchor_day' => $this->anchorDay,
            'next_due_date' => $this->nextDueDate,
            'notes' => $this->notes,
        ];
    }

    private static function assertId(string $id, string $field): void
    {
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1 || self::compareDigits($id, '18446744073709551615') > 0) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function assertText(string $value, int $maximumLength, string $field): void
    {
        $length = preg_match_all('/./us', $value);

        if (preg_match('//u', $value) !== 1 || trim($value) === '' || $length === false || $length > $maximumLength) {
            throw new InvalidArgumentException($field . ' is required and has an invalid length.');
        }
    }

    private static function assertNullableText(?string $value, string $field): void
    {
        if ($value !== null && preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException($field . ' must contain valid text.');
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
