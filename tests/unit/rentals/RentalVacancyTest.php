<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalVacancy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RentalVacancyTest extends TestCase
{
    public function testVacancyOverlapIncludesBothBoundaryDates(): void
    {
        $vacancy = new RentalVacancy('1', '2', '3', '2026-03-10', '2026-03-20');

        self::assertTrue($vacancy->overlaps('2026-03-01', '2026-03-10'));
        self::assertTrue($vacancy->overlaps('2026-03-20', '2026-03-25'));
        self::assertFalse($vacancy->overlaps('2026-03-01', '2026-03-09'));
        self::assertFalse($vacancy->overlaps('2026-03-21', null));
    }

    public function testOpenVacancyAndOpenLeaseOverlap(): void
    {
        $vacancy = new RentalVacancy('1', '2', '3', '2026-03-10', null);

        self::assertFalse($vacancy->overlaps('2026-01-01', '2026-03-09'));
        self::assertTrue($vacancy->overlaps('2026-01-01', null));
        self::assertTrue($vacancy->overlaps('2026-04-01', null));
    }

    public function testRejectsEndBeforeStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RentalVacancy('1', '2', '3', '2026-03-10', '2026-03-09');
    }

    public function testRejectsInvalidComparedPeriod(): void
    {
        $vacancy = new RentalVacancy('1', '2', '3', '2026-03-10', null);

        $this->expectException(InvalidArgumentException::class);
        $vacancy->overlaps('2026-04-30', '2026-04-01');
    }
}
