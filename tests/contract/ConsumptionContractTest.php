<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Consumption\ConsumptionRecord;
use FinTrack\Domain\Consumption\ConsumptionService;
use FinTrack\Domain\Reports\ConsumptionReportService;
use FinTrack\Http\Controllers\ConsumptionController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\ConsumptionRepository;
use PHPUnit\Framework\TestCase;

final class ConsumptionContractTest extends TestCase
{
    public function testCreateEditAndReportUseAuthenticatedOwner(): void
    {
        $repository = $this->createMock(ConsumptionRepository::class);
        $record = new ConsumptionRecord('7', '42', 'electricity', '2026-04-15', '2026-04', '100', '125', 'kWh', null, null, null, null);
        $repository->expects(self::once())->method('create')->with('42', self::callback(
            static fn (array $values): bool => $values['period'] === '2026-04' && $values['quantity'] === '125'
        ))->willReturn($record);
        $repository->expects(self::once())->method('update')->with('42', '7', self::isType('array'))->willReturn($record);
        $repository->method('findForPeriod')->with('42', '2026-04-01', '2026-04-30', null)->willReturn([$record]);
        $router = $this->router($repository);
        $context = $this->context([
            'category' => 'electricity',
            'date' => '2026-04-15',
            'amount' => '100',
            'quantity' => '125',
            'unit' => 'kWh',
        ]);
        self::assertSame(201, $router->dispatch('POST', '/consumption', $context)->status());
        self::assertSame(200, $router->dispatch('PATCH', '/consumption/7', $context)->status());
        $report = $router->dispatch('GET', '/consumption/reports', [
            'session' => ['user_id' => '42'],
            'query' => ['start_date' => '2026-04-01', 'end_date' => '2026-04-30'],
        ]);
        self::assertSame(200, $report->status());
        self::assertStringContainsString('Identical validated units', $report->body());
    }

    public function testOwnerInjectionAndCrossOwnerIdAreRejected(): void
    {
        $repository = $this->createMock(ConsumptionRepository::class);
        $repository->expects(self::never())->method('create');
        $router = $this->router($repository);
        $context = $this->context([
            'category' => 'electricity',
            'date' => '2026-04-15',
            'amount' => '100',
            'owner_id' => '43',
        ]);
        self::assertSame(422, $router->dispatch('POST', '/consumption', $context)->status());
        self::assertSame(401, $router->dispatch('POST', '/consumption', [
            'session' => ['csrf_token' => str_repeat('a', 64)],
            'csrf_request_token' => str_repeat('a', 64),
            'body' => ['category' => 'electricity', 'date' => '2026-04-15', 'amount' => '100'],
        ])->status());
    }

    private function router(ConsumptionRepository $repository): Router
    {
        $router = new Router();
        (new ConsumptionController(
            new ConsumptionService($repository),
            new ConsumptionReportService($repository),
            new AuthMiddleware()
        ))->registerRoutes($router);
        return $router;
    }

    /** @param array<string,mixed> $body */
    private function context(array $body): array
    {
        $token = str_repeat('a', 64);
        return ['session' => ['user_id' => '42', 'csrf_token' => $token], 'csrf_request_token' => $token, 'body' => $body];
    }
}
