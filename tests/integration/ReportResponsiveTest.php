<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Http\Controllers\ReportController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use PHPUnit\Framework\TestCase;

final class ReportResponsiveTest extends TestCase
{
    public function testReportViewHasLabeledFiltersDrilldownsAndResponsiveSharedLayout(): void
    {
        $service = $this->createMock(ReportService::class);
        $service->expects(self::once())
            ->method('buildReport')
            ->willReturn([
                'period' => (new ReportPeriod(
                    '77',
                    '42',
                    'monthly',
                    '2026-05-01',
                    '2026-05-31',
                    'source_specific',
                    'earning_period',
                    'due_date'
                ))->toArray(),
                'metrics' => [
                    'income' => ['amount' => '900000', 'count' => 1, 'basis' => 'earning_period'],
                    'actual_spending' => ['amount' => '300000', 'count' => 2, 'basis' => 'transaction_date'],
                    'budget' => [
                        'planned_amount' => '500000',
                        'actual_amount' => '300000',
                        'variance' => '200000',
                        'basis' => 'budget_month',
                    ],
                    'net_cash_flow' => ['amount' => '600000', 'count' => 3, 'basis' => 'transaction_date'],
                    'bills' => [
                        'amount' => null,
                        'amount_available' => false,
                        'count' => 1,
                        'basis' => 'due_date',
                    ],
                    'category_spending' => [
                        ['category' => 'Household costs', 'amount' => '300000', 'count' => 2],
                    ],
                    'contributions' => ['amount' => '0', 'count' => 0, 'basis' => 'contribution_date', 'categories' => []],
                    'snapshots' => [
                        'basis' => 'snapshot_date',
                        'count' => 1,
                        'records' => [[
                            'id' => '80',
                            'date' => '2026-05-31',
                            'description' => 'Synthetic account',
                            'amount' => '1000000',
                            'review_status' => 'unreviewed',
                        ]],
                    ],
                ],
                'comparison' => [
                    'period' => [
                        'start_date' => '2026-04-01',
                        'end_date' => '2026-04-30',
                    ],
                    'metrics' => [
                        'income' => ['amount' => '800000'],
                        'actual_spending' => ['amount' => '200000'],
                        'net_cash_flow' => ['amount' => '600000'],
                    ],
                ],
            ]);

        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new ReportController($service))->registerRoutes($router);
        $response = $router->dispatch('GET', '/reports?period=2026-05', [
            'session' => ['user_id' => '42'],
            'query' => ['period' => '2026-05'],
        ]);
        $markup = $response->body();
        $styles = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');

        self::assertSame(200, $response->status());
        self::assertStringContainsString('<label for="report-period">', $markup);
        self::assertStringContainsString('<label for="income-basis">', $markup);
        self::assertStringContainsString('<label for="bill-basis">', $markup);
        self::assertStringContainsString('id="primary-navigation"', $markup);
        self::assertStringContainsString('id="main-content"', $markup);
        self::assertStringContainsString('href="/reports/77/records?metric=income&amp;period=', $markup);
        self::assertStringContainsString('Household costs', $markup);
        self::assertIsString($styles);
        self::assertStringContainsString('min-height: 44px', $styles);
        self::assertStringContainsString(':focus-visible', $styles);
        self::assertStringContainsString('@media (max-width: 48rem)', $styles);
        self::assertStringContainsString('grid-template-columns: minmax(0, 1fr)', $styles);
    }
}
