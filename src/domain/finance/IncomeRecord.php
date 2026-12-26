<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class IncomeRecord
{
    public string $id;
    public string $ownerId;
    public string $incomeType;
    public ?string $sourceId;
    public string $amount;
    public string $earningPeriod;
    public ?string $receivedDate;
    public ?string $sourceName;
    public ?string $notes;
    public ?int $fiscalYear;
    public ?int $fiscalQuarter;
    public ?string $transactionId;
    public ?string $seedSourceKey;
    public ?string $seedPayloadHash;

    /**
     * @param list<SalaryComponent> $components
     */
    public function __construct(
        string $id,
        string $ownerId,
        string $incomeType,
        ?string $sourceId,
        string $amount,
        string $earningPeriod,
        ?string $receivedDate,
        ?string $sourceName,
        ?string $notes,
        ?int $fiscalYear,
        ?int $fiscalQuarter,
        ?string $transactionId,
        ?string $seedSourceKey,
        ?string $seedPayloadHash,
        public array $components,
        public string $status = 'active',
        public bool $changeable = false
    ) {
        self::assertId($id, 'IncomeRecord.id');
        self::assertId($ownerId, 'IncomeRecord.owner_id');
        self::assertNullableId($sourceId, 'IncomeRecord.source_id');
        self::assertNullableId($transactionId, 'IncomeRecord.transaction_id');

        if (!in_array($incomeType, ['salary', 'other'], true)) {
            throw new InvalidArgumentException('IncomeRecord.income_type is invalid.');
        }
        if (!in_array($status, ['active', 'void'], true)) {
            throw new InvalidArgumentException('IncomeRecord.status is invalid.');
        }

        try {
            $normalizedAmount = (string) Money::fromIdr($amount);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('IncomeRecord.amount must be a whole-IDR amount.');
        }

        if (str_starts_with($normalizedAmount, '-')) {
            throw new InvalidArgumentException('IncomeRecord.amount cannot be negative.');
        }

        if (
            preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $earningPeriod) !== 1
        ) {
            throw new InvalidArgumentException('IncomeRecord.earning_period must use YYYY-MM.');
        }

        if ($receivedDate !== null) {
            self::assertDate($receivedDate, 'IncomeRecord.received_date');
        }

        self::assertNullableText($sourceName, 200, 'IncomeRecord.source_name');
        self::assertNullableText($notes, null, 'IncomeRecord.notes');

        if ($fiscalYear !== null && ($fiscalYear < 0 || $fiscalYear > 65535)) {
            throw new InvalidArgumentException('IncomeRecord.fiscal_year is invalid.');
        }

        if ($fiscalQuarter !== null && ($fiscalQuarter < 1 || $fiscalQuarter > 4)) {
            throw new InvalidArgumentException('IncomeRecord.fiscal_quarter must be between 1 and 4.');
        }

        self::assertSeedSourceKey($seedSourceKey, 'IncomeRecord.seed_source_key');
        self::assertSeedPayloadHash($seedPayloadHash, 'IncomeRecord.seed_payload_hash');

        if (!array_is_list($components)) {
            throw new InvalidArgumentException('IncomeRecord.components must be a list.');
        }

        foreach ($components as $component) {
            if (
                !$component instanceof SalaryComponent
                || $component->ownerId !== $ownerId
                || $component->incomeRecordId !== $id
            ) {
                throw new InvalidArgumentException('IncomeRecord.components must belong to this owner and record.');
            }
        }

        if ($incomeType !== 'salary' && $components !== []) {
            throw new InvalidArgumentException('Only salary records can contain salary components.');
        }

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->incomeType = $incomeType;
        $this->sourceId = $sourceId;
        $this->amount = $normalizedAmount;
        $this->earningPeriod = $earningPeriod;
        $this->receivedDate = $receivedDate;
        $this->sourceName = $sourceName;
        $this->notes = $notes;
        $this->fiscalYear = $fiscalYear;
        $this->fiscalQuarter = $fiscalQuarter;
        $this->transactionId = $transactionId;
        $this->seedSourceKey = $seedSourceKey;
        $this->seedPayloadHash = $seedPayloadHash;
    }

    /**
     * @return array{component_total: string, take_home_amount: string, difference: string, matches: bool}|null
     */
    public function componentReconciliation(): ?array
    {
        if ($this->incomeType !== 'salary') {
            return null;
        }

        $total = Money::fromIdr('0');
        $hasNonTakeHomeComponent = false;

        foreach ($this->components as $component) {
            if (self::isTakeHomeComponent($component->componentType)) {
                continue;
            }

            $total = $total->add(Money::fromIdr($component->amount));
            $hasNonTakeHomeComponent = true;
        }

        if (!$hasNonTakeHomeComponent) {
            return null;
        }

        $difference = $total->subtract(Money::fromIdr($this->amount));

        return [
            'component_total' => (string) $total,
            'take_home_amount' => $this->amount,
            'difference' => (string) $difference,
            'matches' => (string) $difference === '0',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'income_type' => $this->incomeType,
            'source_id' => $this->sourceId,
            'amount' => $this->amount,
            'earning_period' => $this->earningPeriod,
            'received_date' => $this->receivedDate,
            'source_name' => $this->sourceName,
            'notes' => $this->notes,
            'fiscal_year' => $this->fiscalYear,
            'fiscal_quarter' => $this->fiscalQuarter,
            'transaction_id' => $this->transactionId,
            'status' => $this->status,
            'components' => array_map(
                static fn (SalaryComponent $component): array => $component->toArray(),
                $this->components
            ),
            'component_reconciliation' => $this->componentReconciliation(),
        ];
    }

    private static function isTakeHomeComponent(string $componentType): bool
    {
        return str_replace(['-', ' '], '_', strtolower(trim($componentType))) === 'take_home_pay';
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
