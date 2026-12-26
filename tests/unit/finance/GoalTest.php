<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Goal;
use FinTrack\Domain\Finance\GoalProgressEntry;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\GoalValidationException;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class GoalTest extends TestCase
{
    public function testProgressIncludesEntriesAndClampsRemaining(): void
    {
        $entries = [
            new GoalProgressEntry('1', '42', '7', '2026-01-01', '600', '5'),
            new GoalProgressEntry('2', '42', '7', '2026-02-01', '500', '5'),
        ];
        $goal = new Goal('7', '42', 'Emergency', '1000', '2027-01-01', 'archived', $entries);
        self::assertSame('1100', $goal->progress());
        self::assertSame('0', $goal->remaining());
        self::assertCount(2, $goal->toArray()['progress_entries']);
        self::assertSame('archived', $goal->status);
    }

    public function testLargeAggregateDoesNotOverflowIndividualStoragePrecision(): void
    {
        $entries = [
            new GoalProgressEntry('1', '42', '7', '2026-01-01', '99999999999999999999'),
            new GoalProgressEntry('2', '42', '7', '2026-01-02', '1'),
        ];
        $goal = new Goal('7', '42', 'Target', '99999999999999999999', '2027-01-01', 'active', $entries);
        self::assertSame('100000000000000000000', $goal->progress());
        self::assertSame('0', $goal->remaining());
    }

    public function testRemainingAndInvalidForeignEntry(): void
    {
        $entry = new GoalProgressEntry('1', '42', '7', '2026-01-01', '250');
        $goal = new Goal('7', '42', 'Target', '1000', '2027-01-01', 'active', [$entry]);
        self::assertSame('750', $goal->remaining());
        $this->expectException(GoalValidationException::class);
        new Goal('7', '43', 'Target', '1000', '2027-01-01', 'active', [$entry]);
    }

    public function testRejectsInvalidDateAndAmount(): void
    {
        try {
            new GoalProgressEntry('1', '42', '7', '2026-02-30', '10');
            self::fail('Invalid dates must be rejected.');
        } catch (GoalValidationException $exception) {
            self::assertSame('date', $exception->field);
        }
        $this->expectException(GoalValidationException::class);
        new GoalProgressEntry('1', '42', '7', '2026-02-01', '0');
    }

    public function testEntryDelegatesSameOwnerLinkWithoutCreatingACashMovement(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('addEntry')->with('42', '7', '2026-02-01', '200', '5')
            ->willReturn(new GoalProgressEntry('1', '42', '7', '2026-02-01', '200', '5'));
        $entry = (new GoalService($repository))->addEntry('42', '7', [
            'date' => '2026-02-01', 'amount' => '200', 'transaction_id' => '5',
        ]);
        self::assertSame('5', $entry->transactionId);
    }

    public function testForeignTransactionRejectionIsPreserved(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('addEntry')->with('42', '7', '2026-02-01', '200', '99')
            ->willThrowException(new HttpException(404, 'The transaction was not found.'));
        $this->expectException(HttpException::class);
        (new GoalService($repository))->addEntry('42', '7', [
            'date' => '2026-02-01', 'amount' => '200', 'transaction_id' => '99',
        ]);
    }

    public function testArchivePreservesProgressHistory(): void
    {
        $entry = new GoalProgressEntry('1', '42', '7', '2026-02-01', '200');
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('archive')->with('42', '7')
            ->willReturn(new Goal('7', '42', 'Goal', '500', '2027-01-01', 'archived', [$entry]));
        $goal = (new GoalService($repository))->archive('42', '7', []);
        self::assertSame('archived', $goal->status);
        self::assertSame('200', $goal->progress());
        self::assertSame('300', $goal->remaining());
        self::assertCount(1, $goal->entries);
    }
}
