<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class SalaryComponent
{
    public string $id;
    public string $ownerId;
    public string $incomeRecordId;
    public string $componentType;
    public string $amount;
    public ?string $notes;
    public ?string $seedSourceKey;
    public ?string $seedPayloadHash;

    public function __construct(
        string $id,
        string $ownerId,
        string $incomeRecordId,
        string $componentType,
        string $amount,
        ?string $notes,
        ?string $seedSourceKey,
        ?string $seedPayloadHash
    ) {
        self::assertId($id, 'SalaryComponent.id');
        self::assertId($ownerId, 'SalaryComponent.owner_id');
        self::assertId($incomeRecordId, 'SalaryComponent.income_record_id');
        $componentType = trim($componentType);
        $length = preg_match_all('/./us', $componentType);

        if (
            preg_match('//u', $componentType) !== 1
            || $componentType === ''
            || $length === false
            || $length > 60
        ) {
            throw new InvalidArgumentException('SalaryComponent.component_type is required and at most 60 characters.');
        }

        try {
            $amount = (string) Money::fromIdr($amount);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('SalaryComponent.amount must be a signed whole-IDR amount.');
        }

        self::assertNullableText($notes, 'SalaryComponent.notes');
        self::assertSeedSourceKey($seedSourceKey);
        self::assertSeedPayloadHash($seedPayloadHash);

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->incomeRecordId = $incomeRecordId;
        $this->componentType = $componentType;
        $this->amount = $amount;
        $this->notes = $notes;
        $this->seedSourceKey = $seedSourceKey;
        $this->seedPayloadHash = $seedPayloadHash;
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'component_type' => $this->componentType,
            'amount' => $this->amount,
            'notes' => $this->notes,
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

    private static function assertNullableText(?string $value, string $field): void
    {
        if ($value !== null && preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException($field . ' must contain valid text.');
        }
    }

    private static function assertSeedSourceKey(?string $value): void
    {
        if (
            $value !== null
            && ($value === '' || strlen($value) > 191 || preg_match('/\A[\x20-\x7E]+\z/', $value) !== 1)
        ) {
            throw new InvalidArgumentException('SalaryComponent.seed_source_key is invalid.');
        }
    }

    private static function assertSeedPayloadHash(?string $value): void
    {
        if ($value !== null && preg_match('/\A[a-f0-9]{64}\z/', $value) !== 1) {
            throw new InvalidArgumentException('SalaryComponent.seed_payload_hash is invalid.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
