<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Consumption\ConsumptionRecord;
use FinTrack\Domain\Consumption\ConsumptionService;
use FinTrack\Domain\Reports\ConsumptionReportService;
use FinTrack\Persistence\ConsumptionRepository;
use PHPUnit\Framework\TestCase;

final class ConsumptionWorkflowTest extends TestCase
{
    public function testLinkedBillsAndTransactionsRemainAnalyticAndSingleCounted(): void
    {
        $records = [
            new ConsumptionRecord('1', '42', 'electricity', '2026-04-10', '2026-04', '100', '125', 'kWh', '31', null, 'Grid', null),
            new ConsumptionRecord('2', '42', 'electricity', '2026-04-15', '2026-04', '100', '150', 'kWh', null, '21', 'Utility', null),
            new ConsumptionRecord('3', '42', 'internet', '2026-04-20', '2026-04', '75', null, null, null, null, null, null),
        ];
        $repository = $this->createMock(ConsumptionRepository::class);
        $repository->method('findForPeriod')->with('42', '2026-04-01', '2026-04-30', null)->willReturn($records);
        $report = (new ConsumptionReportService($repository))->report('42', '2026-04-01', '2026-04-30');
        self::assertSame('200', $report['totals'][0]['amount']);
        self::assertSame('75', $report['totals'][3]['amount']);
        self::assertSame(1, $report['records'][0]['cash_movement_counted']);
        self::assertSame(1, $report['records'][1]['cash_movement_counted']);
        self::assertSame(0, $report['records'][2]['cash_movement_counted']);
        self::assertCount(2, array_filter(
            $report['usage'],
            static fn (array $row): bool => $row['category'] === 'electricity' && $row['unit'] === 'kWh'
        ));
    }

    public function testCrossOwnerReadAndAnalyticsAreExcluded(): void
    {
        $repository = $this->createMock(ConsumptionRepository::class);
        $repository->expects(self::once())->method('findByOwnerAndId')->with('42', '7')->willReturn(null);
        $repository->expects(self::once())->method('findForPeriod')->with('42', '2026-04-01', '2026-04-30', null)->willReturn([]);
        $service = new ConsumptionService($repository);
        self::assertNull($service->find('42', '7'));
        $report = (new ConsumptionReportService($repository))->report('42', '2026-04-01', '2026-04-30');
        self::assertSame([], $report['records']);
        foreach ($report['totals'] as $total) {
            self::assertSame('0', $total['amount']);
        }
    }
}
