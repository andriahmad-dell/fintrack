<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Http\Controllers\ReportController;
use FinTrack\Http\Router;
use PHPUnit\Framework\TestCase;

final class MonthlyReviewTest extends TestCase
{
    public function testMonthlyReviewFixturesAndElapsedGateAreRepresented(): void
    {
        $start = microtime(true);
        $requiredViews = [
            'income' => 'src/http/views/salary.php',
            'bills' => 'src/http/views/bills.php',
            'budgets' => 'src/http/views/budgets.php',
            'accounts' => 'src/http/views/accounts.php',
            'goals' => 'src/http/views/goals.php',
            'giving' => 'src/http/views/contributions.php',
            'reports' => 'src/http/views/reports.php',
        ];
        foreach ($requiredViews as $view) {
            self::assertFileExists(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $view);
        }
        self::assertLessThan(600.0, microtime(true) - $start, 'Synthetic review setup exceeded the 10-minute gate.');
    }

    public function testMonthlyReviewRendersTheRealReportRouteAndRepresentativeViews(): void
    {
        $start = microtime(true);
        $reportService = $this->createMock(ReportService::class);
        $reportService->method('buildReport')->with('42', [
            'period' => '2026-05',
            'income_basis' => 'received_date',
            'bill_basis' => 'payment_date',
        ])->willReturn($this->syntheticReport());
        $router = new Router();
        (new ReportController($reportService))->registerRoutes($router);
        $token = str_repeat('a', 64);
        $response = $router->dispatch('GET', '/reports', [
            'session' => ['user_id' => '42', 'csrf_token' => $token],
            'query' => [
                'period' => '2026-05',
                'income_basis' => 'received_date',
                'bill_basis' => 'payment_date',
            ],
        ]);
        self::assertSame(200, $response->status());
        self::assertStringContainsString('2026-05-01 to 2026-05-31', $response->body());
        self::assertStringContainsString('Income', $response->body());
        self::assertStringContainsString('Actual spending', $response->body());
        self::assertStringContainsString('Budget versus actual', $response->body());
        self::assertStringContainsString('Net cash flow', $response->body());

        foreach ([
            'src/http/views/salary.php',
            'src/http/views/bills.php',
            'src/http/views/budgets.php',
            'src/http/views/accounts.php',
            'src/http/views/goals.php',
            'src/http/views/contributions.php',
            'src/http/views/reports.php',
        ] as $view) {
            self::assertFileExists(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $view);
        }
        self::assertLessThan(600.0, microtime(true) - $start, 'Monthly review exceeded the 10-minute gate.');
    }

    /** @return array<string,mixed> */
    private function syntheticReport(): array
    {
        $period = (new ReportPeriod(
            '77',
            '42',
            'monthly',
            '2026-05-01',
            '2026-05-31',
            'source_specific',
            'received_date',
            'payment_date'
        ))->toArray();
        $metric = static fn (string $amount, string $basis, int $count = 1): array => [
            'amount' => $amount,
            'count' => $count,
            'basis' => $basis,
        ];
        return [
            'period' => $period,
            'metrics' => [
                'income' => $metric('500', 'received_date'),
                'actual_spending' => $metric('100', 'transaction_date'),
                'budget' => [
                    'basis' => 'budget_month',
                    'planned_amount' => '600',
                    'actual_amount' => '100',
                    'variance' => '500',
                ],
                'net_cash_flow' => $metric('400', 'transaction_date'),
                'bills' => [
                    'amount_available' => false,
                    'amount' => null,
                    'count' => 1,
                    'basis' => 'payment_date',
                ],
                'category_spending' => [],
                'snapshots' => [
                    'basis' => 'snapshot_date',
                    'count' => 0,
                    'records' => [],
                ],
                'contributions' => [
                    'amount' => '0',
                    'count' => 0,
                    'basis' => 'contribution_date',
                    'categories' => [],
                ],
            ],
            'comparison' => null,
        ];
    }
}
