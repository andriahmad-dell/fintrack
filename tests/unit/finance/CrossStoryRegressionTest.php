<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Money;
use FinTrack\Domain\Reports\ReportPeriod;
use PHPUnit\Framework\TestCase;

final class CrossStoryRegressionTest extends TestCase
{
    public function testExactMoneyAndPeriodSelectorsRemainSeparateAcrossStories(): void
    {
        $selection = ReportPeriod::parse('2026-04');
        $period = new ReportPeriod(
            '1',
            '42',
            $selection['period_type'],
            $selection['start_date'],
            $selection['end_date'],
            'source_specific',
            'earning_period',
            'due_date'
        );
        $left = Money::fromIdr('9999999999999999999');
        $right = Money::fromIdr('1');
        self::assertSame('10000000000000000000', (string) $left->add($right));
        self::assertSame('monthly', $period->periodType);
        self::assertSame('2026-04-01', $period->startDate);
        self::assertSame('2026-04-30', $period->endDate);
    }
}
