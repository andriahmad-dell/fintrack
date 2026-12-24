<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class IncomeSource
{
    public string $id;
    public string $ownerId;
    public string $name;
    public string $status;

    public function __construct(string $id, string $ownerId, string $name, string $status)
    {
        self::assertId($id, 'IncomeSource.id');
        self::assertId($ownerId, 'IncomeSource.owner_id');
        $name = trim($name);
        $length = preg_match_all('/./us', $name);

        if (
            preg_match('//u', $name) !== 1
            || $name === ''
            || $length === false
            || $length > 120
        ) {
            throw new InvalidArgumentException('IncomeSource.name is required and at most 120 characters.');
        }

        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('IncomeSource.status must be active or inactive.');
        }

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->name = $name;
        $this->status = $status;
    }

    /**
     * @return array{id: string, name: string, status: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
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

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
