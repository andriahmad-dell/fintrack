<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Reports;

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReportPeriodTest extends TestCase
{
    public function testItNormalizesMonthlyAnnualAndCustomPeriodsWithExplicitBases(): void
    {
        self::assertSame([
            'period' => '2026-02',
            'period_type' => 'monthly',
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
            'date_basis' => 'source_specific',
            'income_basis' => 'earning_period',
            'bill_basis' => 'due_date',
        ], ReportPeriod::parse('2026-02'));

        self::assertSame([
            'period' => '2024',
            'period_type' => 'annual',
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
            'date_basis' => 'source_specific',
            'income_basis' => 'received_date',
            'bill_basis' => 'payment_date',
        ], ReportPeriod::parse('2024', 'received_date', 'payment_date'));

        self::assertSame([
            'period' => '2026-02-27..2026-03-02',
            'period_type' => 'range',
            'start_date' => '2026-02-27',
            'end_date' => '2026-03-02',
            'date_basis' => 'source_specific',
            'income_basis' => 'earning_period',
            'bill_basis' => 'due_date',
        ], ReportPeriod::parse('2026-02-27..2026-03-02'));

        self::assertSame('2024-02-29', ReportPeriod::parse('2024-02')['end_date']);
    }

    public function testItRejectsOutOfRangeIdsAndMismatchedCalendarBounds(): void
    {
        foreach ([
            ['18446744073709551616', '42', 'monthly', '2026-05-01', '2026-05-31'],
            ['77', '42', 'monthly', '2026-05-02', '2026-05-31'],
            ['77', '42', 'annual', '2026-01-01', '2026-11-30'],
        ] as [$id, $ownerId, $periodType, $startDate, $endDate]) {
            try {
                new ReportPeriod(
                    $id,
                    $ownerId,
                    $periodType,
                    $startDate,
                    $endDate,
                    'source_specific',
                    'earning_period',
                    'due_date'
                );
                self::fail('Invalid saved report period was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testItBuildsAnEqualLengthImmediatelyPrecedingComparisonPeriod(): void
    {
        $selection = ReportPeriod::parse('2026-03-01..2026-03-31', 'received_date', 'payment_date');

        self::assertSame([
            'period' => '2026-01-29..2026-02-28',
            'period_type' => 'range',
            'start_date' => '2026-01-29',
            'end_date' => '2026-02-28',
            'date_basis' => 'source_specific',
            'income_basis' => 'received_date',
            'bill_basis' => 'payment_date',
        ], ReportPeriod::comparisonSelection($selection));
    }

    public function testItRejectsMalformedPeriodsAndUnsupportedBases(): void
    {
        foreach ([
            ['2026-02-30', 'earning_period', 'due_date', 'period'],
            ['2026-03-02..2026-03-01', 'earning_period', 'due_date', 'period'],
            ['2026-01..2026-02', 'earning_period', 'due_date', 'period'],
            ['0999-12', 'earning_period', 'due_date', 'period'],
            ['0999', 'earning_period', 'due_date', 'period'],
            ['0999-12-31..1000-01-01', 'earning_period', 'due_date', 'period'],
            ['2026-05', 'received_date', 'earning_period', 'bill_basis'],
            ['2026', 'unknown', 'due_date', 'income_basis'],
        ] as [$period, $incomeBasis, $billBasis, $expectedField]) {
            try {
                ReportPeriod::parse($period, $incomeBasis, $billBasis);
                self::fail('Invalid report selection was accepted.');
            } catch (ReportValidationException $exception) {
                self::assertSame($expectedField, $exception->field);
            }
        }

        self::assertSame('1000-01-01', ReportPeriod::parse('1000')['start_date']);
    }
}
