<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalLease;
use FinTrack\Domain\Rentals\RentalVacancy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RentalLeaseTest extends TestCase
{
    public function testActiveLeaseRejectsBothVacancyBoundaryOverlaps(): void
    {
        $lease = new RentalLease('1', '42', '7', '3', '2026-03-10', '2026-03-20', '1000', 'monthly', 'active');

        self::assertTrue($lease->conflictsWithVacancy(new RentalVacancy('1', '42', '7', '2026-03-01', '2026-03-10')));
        self::assertTrue($lease->conflictsWithVacancy(new RentalVacancy('2', '42', '7', '2026-03-20', null)));
        self::assertFalse($lease->conflictsWithVacancy(new RentalVacancy('3', '42', '7', '2026-03-21', null)));
        self::assertFalse($lease->conflictsWithVacancy(new RentalVacancy('4', '42', '8', '2026-03-10', null)));
    }

    public function testRejectsInvalidLeaseDateOrder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RentalLease('1', '42', '7', '3', '2026-03-10', '2026-03-09', '1000', 'monthly', 'active');
    }

    public function testOpenLeaseAndInactiveLeaseAreHandledSeparately(): void
    {
        $vacancy = new RentalVacancy('1', '42', '7', '2026-04-01', null);
        $active = new RentalLease('1', '42', '7', '3', '2026-03-10', null, '1000', 'monthly', 'active');
        $ended = new RentalLease('2', '42', '7', '3', '2026-03-10', null, '1000', 'monthly', 'ended');

        self::assertTrue($active->conflictsWithVacancy($vacancy));
        self::assertFalse($ended->conflictsWithVacancy($vacancy));
        self::assertFalse($active->conflictsWithVacancy(new RentalVacancy('2', '43', '7', '2026-04-01', null)));
    }

    public function testActiveStatusIsCaseInsensitiveForVacancyConflicts(): void
    {
        $lease = new RentalLease('1', '42', '7', '3', '2026-03-10', null, '1000', 'monthly', 'Active');
        self::assertTrue($lease->conflictsWithVacancy(new RentalVacancy('1', '42', '7', '2026-03-10', null)));
    }
}
