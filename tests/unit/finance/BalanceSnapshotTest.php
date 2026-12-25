<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\BalanceSnapshot;
use FinTrack\Domain\Finance\Transaction;
use FinTrack\Persistence\AccountRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BalanceSnapshotTest extends TestCase
{
    public function testExactReconciliationAndNonProofOfCompleteHistory(): void
    {
        $matched = BalanceSnapshot::reconcile('10000000000000000000', '10000000000000000000');
        self::assertSame([
            'calculated_balance' => '10000000000000000000',
            'difference' => '0',
            'review_status' => 'matched',
            'complete_history_proven' => false,
        ], $matched);

        $mismatch = BalanceSnapshot::reconcile('9999999999999999999', '10000000000000000000');
        self::assertSame([
            'calculated_balance' => '10000000000000000000',
            'difference' => '-1',
            'review_status' => 'needs_review',
            'complete_history_proven' => false,
        ], $mismatch);

        $underdetermined = BalanceSnapshot::reconcile('500000', null);
        self::assertSame([
            'calculated_balance' => null,
            'difference' => null,
            'review_status' => 'underdetermined',
            'complete_history_proven' => false,
        ], $underdetermined);

        $matchedSnapshot = new BalanceSnapshot('1', '42', '10', '2098-01-31', '500', '500', '0', 'matched');
        self::assertFalse($matchedSnapshot->isConfirmedAnchor());
        self::assertTrue((new BalanceSnapshot('2', '42', '10', '2098-01-31', '500', null, null, 'confirmed'))->isConfirmedAnchor());

        $this->expectException(InvalidArgumentException::class);
        new BalanceSnapshot('3', '42', '10', '2098-01-31', '500', '400', '0', 'needs_review');
    }

    public function testDateBoundariesAndConfirmedAnchorDistinction(): void
    {
        $service = new AccountService($this->createMock(AccountRepository::class));
        $account = new Account('10', '42', 'Main Bank', null, 'bank', '****1234', '1000000', '2098-01-01');

        $transactions = [
            // Dated BEFORE opening_date -> must be excluded from live & opening-anchored snapshots
            new Transaction('1', '42', 'income', 'posted', '500000', '2097-12-31', 'Old', '10'),
            // Dated ON opening_date -> must be excluded (anchor date is exclusive!)
            new Transaction('2', '42', 'expense', 'posted', '200000', '2098-01-01', 'Cutoff day', '10'),
            // Posted after anchor, before snapshot -> included
            new Transaction('3', '42', 'expense', 'posted', '100000', '2098-01-10', 'Food', '10'),
            // Void on snapshot_date -> excluded
            new Transaction('4', '42', 'expense', 'void', '777777', '2098-01-15', 'Voided', '10'),
            // Posted ON snapshot_date -> included!
            new Transaction('5', '42', 'income', 'posted', '50000', '2098-01-15', 'Bonus', '10'),
            // Posted after 2098-01-15 -> excluded from 2098-01-15 snapshot, included in 2098-01-31
            new Transaction('6', '42', 'expense', 'posted', '25000', '2098-01-20', 'Transit', '10'),
        ];

        // Live balance = 1,000,000 - 100,000 + 50,000 - 25,000 = 925,000
        self::assertSame('925000', $service->calculateLiveBalance($account, $transactions));

        // 1. Snapshot ON opening_date with NO strictly prior confirmed snapshot -> underdetermined!
        self::assertNull($service->calculateSnapshotBalance($account, '2098-01-01', $transactions, []));

        // 2. Snapshot BEFORE opening_date with NO prior confirmed snapshot -> underdetermined!
        self::assertNull($service->calculateSnapshotBalance($account, '2097-12-31', $transactions, []));

        // 3. Snapshot on 2098-01-15 anchored at opening_balance (2098-01-01):
        //    1,000,000 - 100,000 + 50,000 = 950,000
        $jan15 = $service->calculateSnapshotBalance($account, '2098-01-15', $transactions, []);
        self::assertSame([
            'calculated_balance' => '950000',
            'anchor_date' => '2098-01-01',
            'anchor_type' => 'opening_balance',
            'anchor_balance' => '1000000',
        ], $jan15);

        // 4. A merely MATCHED (non-confirmed) snapshot on 2098-01-15 MUST NOT become the anchor for 2098-01-31!
        $merelyMatched = new BalanceSnapshot('100', '42', '10', '2098-01-15', '999999', '999999', '0', 'matched');
        $unreviewed = new BalanceSnapshot('101', '42', '10', '2098-01-16', '888888', null, null, 'unreviewed');
        $needsReview = new BalanceSnapshot('102', '42', '10', '2098-01-17', '777777', '950000', '-172223', 'needs_review');
        $jan31Unconfirmed = $service->calculateSnapshotBalance(
            $account,
            '2098-01-31',
            $transactions,
            [$merelyMatched, $unreviewed, $needsReview]
        );
        self::assertSame([
            'calculated_balance' => '925000',
            'anchor_date' => '2098-01-01',
            'anchor_type' => 'opening_balance',
            'anchor_balance' => '1000000',
        ], $jan31Unconfirmed);

        // 5. An explicitly CONFIRMED snapshot on 2098-01-15 IS used as the anchor for 2098-01-31!
        //    800,000 (confirmed) - 25,000 (2098-01-20) = 775,000
        $confirmedAnchor = new BalanceSnapshot('103', '42', '10', '2098-01-15', '800000', null, null, 'confirmed');
        $jan31Confirmed = $service->calculateSnapshotBalance(
            $account,
            '2098-01-31',
            $transactions,
            [$confirmedAnchor]
        );
        self::assertSame([
            'calculated_balance' => '775000',
            'anchor_date' => '2098-01-15',
            'anchor_type' => 'confirmed_snapshot',
            'anchor_balance' => '800000',
        ], $jan31Confirmed);

        // 6. A historical snapshot BEFORE opening_date CAN reconcile when a strictly prior confirmed snapshot exists
        $historicalConfirmed = new BalanceSnapshot('104', '42', '10', '2097-12-01', '400000', null, null, 'confirmed');
        $dec31 = $service->calculateSnapshotBalance(
            $account,
            '2097-12-31',
            $transactions,
            [$historicalConfirmed]
        );
        self::assertSame([
            'calculated_balance' => '900000',
            'anchor_date' => '2097-12-01',
            'anchor_type' => 'confirmed_snapshot',
            'anchor_balance' => '400000',
        ], $dec31);
    }
}
