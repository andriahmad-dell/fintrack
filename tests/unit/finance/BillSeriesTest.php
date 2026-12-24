<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\BillSeries;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BillSeriesTest extends TestCase
{
    public function testMonthlyScheduleClampsShortMonthsWithoutChangingAnchorDay(): void
    {
        $series = $this->series('monthly', '2098-01-31', 31, '2098-01-31');

        self::assertSame('2098-02-28', $series->nextDueDateAfterApproval());
        $february = $this->series('monthly', '2098-01-31', 31, '2098-02-28');
        self::assertSame('2098-03-31', $february->nextDueDateAfterApproval());
    }

    public function testQuarterlyAndYearlyCadencesPreserveTheirAnchorDay(): void
    {
        self::assertSame(
            '2098-04-30',
            $this->series('quarterly', '2098-01-31', 31, '2098-01-31')->nextDueDateAfterApproval()
        );
        self::assertSame(
            '2099-02-28',
            $this->series('yearly', '2096-02-29', 29, '2098-02-28')->nextDueDateAfterApproval()
        );
    }

    public function testScheduleOverrideKeepsTheOriginalAnchorDayForLaterOccurrences(): void
    {
        $edited = $this->series('quarterly', '2098-01-31', 31, '2098-03-15');

        self::assertSame('2098-03-15', $edited->nextDueDate);
        self::assertSame('2098-01-31', $edited->anchorDueDate);
        self::assertSame(31, $edited->anchorDay);
        self::assertSame('2098-06-30', $edited->nextDueDateAfterApproval());
    }

    public function testPausedOrInactiveSeriesCannotAdvanceAndStatusDoesNotChangeSchedule(): void
    {
        $active = $this->series('monthly', '2098-01-31', 31, '2098-01-31');
        $paused = $active->withStatus('paused');
        $inactive = $active->withStatus('inactive');

        self::assertSame('2098-01-31', $paused->nextDueDate);
        self::assertSame('2098-01-31', $inactive->nextDueDate);

        foreach ([$paused, $inactive] as $series) {
            try {
                $series->nextDueDateAfterApproval();
                self::fail('A non-active series advanced its schedule.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testItRejectsUnsupportedCadencesAndInvalidAnchorDays(): void
    {
        foreach ([
            ['recurrence' => 'weekly', 'anchorDay' => 31, 'anchorDueDate' => '2098-01-31'],
            ['recurrence' => 'monthly', 'anchorDay' => 30, 'anchorDueDate' => '2098-01-31'],
            ['recurrence' => 'monthly', 'anchorDay' => 31, 'anchorDueDate' => '2098-01-31', 'status' => 'deleted'],
        ] as $changes) {
            try {
                $this->series(
                    $changes['recurrence'],
                    $changes['anchorDueDate'],
                    $changes['anchorDay'],
                    $changes['anchorDueDate'],
                    $changes['status'] ?? 'active'
                );
                self::fail('An invalid bill series was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function series(
        string $recurrence,
        string $anchorDueDate,
        int $anchorDay,
        string $nextDueDate,
        string $status = 'active'
    ): BillSeries {
        return new BillSeries(
            id: '12',
            ownerId: '8',
            name: 'Rent',
            category: 'Housing',
            recurrence: $recurrence,
            status: $status,
            anchorDueDate: $anchorDueDate,
            anchorDay: $anchorDay,
            nextDueDate: $nextDueDate,
            notes: null
        );
    }
}
