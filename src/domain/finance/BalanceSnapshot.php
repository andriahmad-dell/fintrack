<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class BalanceSnapshot
{
    public const VALID_REVIEW_STATUSES = [
        'unreviewed',
        'matched',
        'needs_review',
        'underdetermined',
        'confirmed',
    ];

    public string $id;
    public string $ownerId;
    public string $accountId;
    public string $snapshotDate;
    public string $reportedBalance;
    public ?string $calculatedBalance;
    public ?string $difference;
    public string $reviewStatus;
    public ?string $seedSourceKey;
    public ?string $seedPayloadHash;

    public function __construct(
        string $id,
        string $ownerId,
        string $accountId,
        string $snapshotDate,
        string $reportedBalance,
        ?string $calculatedBalance = null,
        ?string $difference = null,
        string $reviewStatus = 'unreviewed',
        ?string $seedSourceKey = null,
        ?string $seedPayloadHash = null
    ) {
        self::assertId($id, 'BalanceSnapshot.id');
        self::assertId($ownerId, 'BalanceSnapshot.owner_id');
        self::assertId($accountId, 'BalanceSnapshot.account_id');
        self::assertDate($snapshotDate, 'BalanceSnapshot.snapshot_date');

        try {
            $normalizedReported = (string) Money::fromIdr($reportedBalance);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('BalanceSnapshot.reported_balance must be a whole-IDR amount.');
        }

        $normalizedCalculated = null;

        if ($calculatedBalance !== null) {
            try {
                $normalizedCalculated = (string) Money::fromIdr($calculatedBalance);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('BalanceSnapshot.calculated_balance must be a whole-IDR amount.');
            }
        }

        $normalizedDifference = null;

        if ($difference !== null) {
            try {
                $normalizedDifference = (string) Money::fromIdr($difference);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('BalanceSnapshot.difference must be a whole-IDR amount.');
            }
        }

        if ($normalizedCalculated === null && $normalizedDifference !== null) {
            throw new InvalidArgumentException('BalanceSnapshot.difference must be null when calculated_balance is null.');
        }

        if ($normalizedCalculated !== null && $normalizedDifference !== null) {
            $expectedDiff = (string) Money::fromIdr($normalizedReported)->subtract(Money::fromIdr($normalizedCalculated));

            if ($normalizedDifference !== $expectedDiff) {
                throw new InvalidArgumentException('BalanceSnapshot.difference must equal reported_balance minus calculated_balance.');
            }
        }

        if (!in_array($reviewStatus, self::VALID_REVIEW_STATUSES, true)) {
            throw new InvalidArgumentException('BalanceSnapshot.review_status is invalid.');
        }

        self::assertSeedSourceKey($seedSourceKey, 'BalanceSnapshot.seed_source_key');
        self::assertSeedPayloadHash($seedPayloadHash, 'BalanceSnapshot.seed_payload_hash');

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->accountId = $accountId;
        $this->snapshotDate = $snapshotDate;
        $this->reportedBalance = $normalizedReported;
        $this->calculatedBalance = $normalizedCalculated;
        $this->difference = $normalizedDifference;
        $this->reviewStatus = $reviewStatus;
        $this->seedSourceKey = $seedSourceKey;
        $this->seedPayloadHash = $seedPayloadHash;
    }

    /**
     * Exact reconciliation outcome for a reported balance against an optional
     * calculated balance. Never alters the reported balance, and never marks a
     * matching balance as a confirmed anchor or proof of complete history.
     *
     * @return array{calculated_balance: ?string, difference: ?string, review_status: string, complete_history_proven: false}
     */
    public static function reconcile(string $reportedBalance, ?string $calculatedBalance): array
    {
        $reported = Money::fromIdr($reportedBalance);

        if ($calculatedBalance === null) {
            return [
                'calculated_balance' => null,
                'difference' => null,
                'review_status' => 'underdetermined',
                'complete_history_proven' => false,
            ];
        }

        $calculated = Money::fromIdr($calculatedBalance);
        $difference = (string) $reported->subtract($calculated);

        return [
            'calculated_balance' => (string) $calculated,
            'difference' => $difference,
            'review_status' => $difference === '0' ? 'matched' : 'needs_review',
            'complete_history_proven' => false,
        ];
    }

    public function isConfirmedAnchor(): bool
    {
        return $this->reviewStatus === 'confirmed';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->accountId,
            'snapshot_date' => $this->snapshotDate,
            'reported_balance' => $this->reportedBalance,
            'calculated_balance' => $this->calculatedBalance,
            'difference' => $this->difference,
            'review_status' => $this->reviewStatus,
            'is_confirmed_anchor' => $this->isConfirmedAnchor(),
            'complete_history_proven' => false,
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

    private static function assertDate(string $date, string $field): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        ) {
            throw new InvalidArgumentException($field . ' must be a valid calendar date.');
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
