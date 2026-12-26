<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Reports\ReportValidationException;
use FinTrack\Http\Controllers\ReportController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use PHPUnit\Framework\TestCase;

final class ReportContractTest extends TestCase
{
    public function testReportUsesTheAuthenticatedOwnerAndReturnsBasisLabeledTotals(): void
    {
        $service = $this->createMock(ReportService::class);
        $service->expects(self::once())
            ->method('buildReport')
            ->with('42', [
                'period' => '2026-05',
                'income_basis' => 'received_date',
                'bill_basis' => 'payment_date',
            ])
            ->willReturn($this->report());

        $response = $this->router($service)->dispatch(
            'GET',
            '/reports?period=2026-05&owner_id=43',
            $this->context([
                'period' => '2026-05',
                'income_basis' => 'received_date',
                'bill_basis' => 'payment_date',
                'owner_id' => '43',
            ])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('2026-05-01 to 2026-05-31', $response->body());
        self::assertStringContainsString('Received date', $response->body());
        self::assertStringContainsString('Payment date', $response->body());
        self::assertStringContainsString('No estimate available', $response->body());
        self::assertStringContainsString('/reports/77/records?metric=income', $response->body());
        self::assertStringContainsString('aria-current="page"', $response->body());
    }

    public function testDrilldownUsesTheAuthenticatedOwnerRatherThanARequestOwner(): void
    {
        $service = $this->createMock(ReportService::class);
        $service->expects(self::once())
            ->method('findRecords')
            ->with('42', '77', 'income')
            ->willReturn([
                'period' => $this->report()['period'],
                'metric' => 'income',
                'basis' => 'received_date',
                'records' => [[
                    'id' => '91',
                    'date' => '2026-05-28',
                    'description' => 'Synthetic salary',
                    'amount' => '900',
                    'basis' => 'Received date',
                ]],
            ]);

        $response = $this->router($service)->dispatch(
            'GET',
            '/reports/77/records?metric=income&owner_id=43',
            $this->context(['metric' => 'income', 'owner_id' => '43'])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Synthetic salary', $response->body());
        self::assertStringNotContainsString('owner_id=43', $response->body());
    }

    public function testInvalidReportPeriodHasAnAccessibleFieldAssociatedError(): void
    {
        $service = $this->createMock(ReportService::class);
        $service->expects(self::once())
            ->method('buildReport')
            ->willThrowException(new ReportValidationException('period', 'Enter a valid report period.'));

        $response = $this->router($service)->dispatch(
            'GET',
            '/reports?period=invalid',
            $this->context(['period' => 'invalid'])
        );

        self::assertSame(422, $response->status());
        self::assertStringContainsString('id="report-period-error"', $response->body());
        self::assertStringContainsString('aria-describedby="report-period-help report-period-error"', $response->body());
        self::assertStringContainsString('Enter a valid report period.', $response->body());
    }

    public function testReportRoutesRequireAnAuthenticatedSession(): void
    {
        $service = $this->createMock(ReportService::class);
        $service->expects(self::never())->method('buildReport');

        $response = $this->router($service)->dispatch('GET', '/reports', ['query' => []]);

        self::assertSame(401, $response->status());
    }

    private function router(ReportService $service): Router
    {
        $controller = new ReportController($service);
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        $controller->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function context(array $query): array
    {
        return [
            'session' => ['user_id' => '42'],
            'query' => $query,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function report(): array
    {
        $period = new ReportPeriod(
            '77',
            '42',
            'monthly',
            '2026-05-01',
            '2026-05-31',
            'source_specific',
            'received_date',
            'payment_date'
        );

        return [
            'period' => $period->toArray(),
            'metrics' => [
                'income' => ['amount' => '900', 'count' => 1, 'basis' => 'received_date'],
                'actual_spending' => ['amount' => '300', 'count' => 1, 'basis' => 'transaction_date'],
                'budget' => [
                    'planned_amount' => '500',
                    'actual_amount' => '300',
                    'variance' => '200',
                    'basis' => 'budget_month',
                ],
                'net_cash_flow' => ['amount' => '600', 'count' => 2, 'basis' => 'transaction_date'],
                'bills' => [
                    'amount' => '100',
                    'amount_available' => true,
                    'count' => 1,
                    'basis' => 'payment_date',
                ],
                'category_spending' => [],
                'contributions' => ['amount' => '0', 'count' => 0, 'basis' => 'contribution_date', 'categories' => []],
                'snapshots' => ['basis' => 'snapshot_date', 'count' => 0, 'records' => []],
            ],
            'comparison' => [
                'period' => [
                    'start_date' => '2026-04-01',
                    'end_date' => '2026-04-30',
                ],
                'metrics' => [
                    'income' => ['amount' => '0'],
                    'actual_spending' => ['amount' => '0'],
                    'net_cash_flow' => ['amount' => '0'],
                ],
            ],
        ];
    }
}
