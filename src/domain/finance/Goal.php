<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

final readonly class Goal
{
    public string $name;
    public string $targetAmount;
    private string $progress;

    /** @param list<GoalProgressEntry> $entries */
    public function __construct(
        public string $id,
        public string $ownerId,
        string $name,
        string $targetAmount,
        public string $targetDate,
        public string $status,
        public array $entries = []
    ) {
        GoalValidation::id($id, 'id');
        GoalValidation::id($ownerId, 'owner_id');
        $this->name = GoalValidation::name($name);
        $this->targetAmount = GoalValidation::amount($targetAmount, 'target_amount');
        GoalValidation::date($targetDate, 'target_date');
        if (!in_array($status, ['active', 'archived'], true)) {
            throw new GoalValidationException('status', 'Select a valid goal status.');
        }
        if (!array_is_list($entries)) {
            throw new GoalValidationException('entries', 'Goal entries must be a list.');
        }
        $total = '0';
        $ids = [];
        foreach ($entries as $entry) {
            if (!$entry instanceof GoalProgressEntry || $entry->ownerId !== $ownerId || $entry->goalId !== $id
                || isset($ids[$entry->id])) {
                throw new GoalValidationException('entries', 'Each entry must uniquely belong to this goal and owner.');
            }
            $ids[$entry->id] = true;
            $total = self::addDigits($total, $entry->amount);
        }
        $this->progress = $total;
    }

    public function progress(): string
    {
        return $this->progress;
    }

    public function remaining(): string
    {
        if (strlen($this->progress) > strlen($this->targetAmount)
            || (strlen($this->progress) === strlen($this->targetAmount)
                && strcmp($this->progress, $this->targetAmount) >= 0)) {
            return '0';
        }
        return (string) Money::fromIdr($this->targetAmount)->subtract(Money::fromIdr($this->progress));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'target_amount' => $this->targetAmount,
            'target_date' => $this->targetDate, 'status' => $this->status,
            'progress' => $this->progress(), 'remaining' => $this->remaining(),
            'progress_entries' => array_map(static fn (GoalProgressEntry $entry): array => $entry->toArray(), $this->entries),
        ];
    }

    private static function addDigits(string $left, string $right): string
    {
        $i = strlen($left) - 1;
        $j = strlen($right) - 1;
        $carry = 0;
        $result = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = $carry + ($i >= 0 ? (int) $left[$i--] : 0) + ($j >= 0 ? (int) $right[$j--] : 0);
            $result = ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }
        return $result;
    }
}
