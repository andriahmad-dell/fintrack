<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\BillSeries;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\Database;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class BillSeriesTest extends TestCase
{
    public function testDuplicateOriginalOccurrenceIsReportedAsConflict(): void
    {
        $pdo = new DuplicateBillSeriesPdo();
        $repository = new BillRepository(new Database($pdo));
        try {
            (new BillService($repository))->approveNextOccurrence('42', '12', '2026-05-01');
            self::fail('An original occurrence conflict must not be reported as success.');
        } catch (BillConflictException $exception) {
            self::assertSame('expected_due_date', $exception->field);
        }
        self::assertSame('2026-05-01', $pdo->originalDate);
        self::assertTrue($pdo->rolledBack);
        self::assertSame('cancelled', $pdo->existingStatus);
        self::assertSame('2026-05-01', $pdo->nextDate);
    }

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

final class DuplicateBillSeriesPdo extends PDO
{
    public bool $rolledBack = false;
    public bool $active = false;
    public string $existingStatus = 'cancelled';
    public string $nextDate = '2026-05-01';
    public ?string $originalDate = null;

    public function __construct()
    {
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new DuplicateBillSeriesStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        return $this->active = true;
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function rollBack(): bool
    {
        $this->active = false;
        return $this->rolledBack = true;
    }
}

final class DuplicateBillSeriesStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private DuplicateBillSeriesPdo $pdo, private string $sql)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'INSERT INTO bills')) {
            $this->pdo->originalDate = $this->parameters[':original_due_date'];
            $duplicate = new PDOException('Duplicate key uq_bills_series_original_due');
            $duplicate->errorInfo = ['23000', 1062, 'Duplicate key'];
            throw $duplicate;
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return ['id' => '12', 'owner_id' => '42', 'name' => 'Bill', 'category' => 'Utilities',
            'recurrence' => 'monthly', 'status' => 'active', 'anchor_due_date' => '2026-05-01',
            'anchor_day' => 1, 'next_due_date' => $this->pdo->nextDate, 'notes' => null];
    }
}
