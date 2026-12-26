<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\IncomeSource;
use FinTrack\Domain\Finance\IncomeSourceConflictException;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Domain\Finance\OtherIncomeValidationException;
use FinTrack\Http\Controllers\OtherIncomeController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Support\ErrorHandler;
use FinTrack\Tests\Support\SalaryComponentPdo;
use PHPUnit\Framework\TestCase;

final class OtherIncomeContractTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testCorrectAndVoidAreOwnerScopedAndProtectedIncomeReturnsConflict(): void
    {
        $service = $this->createMock(OtherIncomeService::class);
        $body = ['amount' => '15000', 'earning_period' => '2098-01', 'received_date' => '2098-02-03'];
        $service->expects(self::once())->method('correct')->with(self::OWNER_ID, '31', $body)->willReturn($this->income());
        $service->expects(self::once())->method('void')->with(self::OWNER_ID, '31')
            ->willThrowException(new \FinTrack\Support\HttpException(409, 'Linked income.'));
        $router = $this->router($service, $this->createMock(IncomeSourceService::class));
        self::assertSame(200, $router->dispatch('PUT', '/other-income/31', $this->context($body))->status());
        self::assertSame(409, $router->dispatch('POST', '/other-income/31/void', $this->context([]))->status());
    }

    public function testOtherIncomeRoutesPreserveLinkedAndForeignRecords(): void
    {
        $pdo = new SalaryComponentPdo();
        $pdo->salary['income_type'] = 'other';
        $pdo->salary['transaction_id'] = '5';
        $pdo->components = [];
        $router = $this->router(new OtherIncomeService(new OtherIncomeRepository(new Database($pdo))), $this->createMock(IncomeSourceService::class));
        $body = ['amount' => '90000', 'earning_period' => '2026-06', 'received_date' => '2026-06-30'];
        $before = [$pdo->salary, $pdo->audit];
        self::assertSame(409, $router->dispatch('PUT', '/other-income/12', $this->context($body))->status());
        self::assertSame(409, $router->dispatch('POST', '/other-income/12/void', $this->context([]))->status());
        $foreign = $this->context($body);
        $foreign['session']['user_id'] = '43';
        self::assertSame(404, $router->dispatch('PUT', '/other-income/12', $foreign)->status());
        $body['received_date'] = 'not-a-date';
        self::assertSame(422, $router->dispatch('PUT', '/other-income/12', $this->context($body))->status());
        self::assertSame($before, [$pdo->salary, $pdo->audit]);
        self::assertSame(0, $pdo->commits);
    }

    public function testReviewUsesTheRequestedPeriodBasisAndShowsTheSource(): void
    {
        $incomeService = $this->createMock(OtherIncomeService::class);
        $sourceService = $this->createMock(IncomeSourceService::class);
        $incomeService->expects(self::once())
            ->method('findForPeriod')
            ->with(self::OWNER_ID, '2098-02', 'received_date')
            ->willReturn([$this->income()]);
        $sourceService->expects(self::once())
            ->method('findAll')
            ->with(self::OWNER_ID)
            ->willReturn([$this->source()]);

        $response = $this->router($incomeService, $sourceService)->dispatch(
            'GET',
            '/other-income?period=2098-02&basis=received_date',
            $this->context([], ['period' => '2098-02', 'basis' => 'received_date'])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('received date', strtolower($response->body()));
        self::assertStringContainsString('Consulting', $response->body());
        self::assertStringContainsString('2098-01', $response->body());
        self::assertStringContainsString('action="/other-income/31"', $response->body());
        self::assertStringContainsString('action="/other-income/31/void"', $response->body());
        self::assertStringContainsString('data-http-method="PUT"', $response->body());
    }

    public function testOtherIncomeCreationUsesTheAuthenticatedOwnerAndReturnsBothDates(): void
    {
        $incomeService = $this->createMock(OtherIncomeService::class);
        $sourceService = $this->createMock(IncomeSourceService::class);
        $incomeService->expects(self::once())
            ->method('create')
            ->with(self::OWNER_ID, [
                'source_id' => '12',
                'amount' => '15000',
                'earning_period' => '2098-01',
                'received_date' => '2098-02-03',
                'notes' => 'Synthetic record.',
            ])
            ->willReturn($this->income());

        $response = $this->router($incomeService, $sourceService)->dispatch(
            'POST',
            '/other-income',
            $this->context([
                'source_id' => '12',
                'amount' => '15000',
                'earning_period' => '2098-01',
                'received_date' => '2098-02-03',
                'notes' => 'Synthetic record.',
            ])
        );

        self::assertSame(201, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('2098-01', $payload['income']['earning_period']);
        self::assertSame('2098-02-03', $payload['income']['received_date']);
        self::assertSame('other', $payload['income']['income_type']);
    }

    public function testProtectedOtherIncomeDoesNotOfferMutationControls(): void
    {
        $income = $this->createMock(OtherIncomeService::class);
        $income->method('findForPeriod')->willReturn([$this->income(false)]);
        $sources = $this->createMock(IncomeSourceService::class);
        $sources->method('findAll')->willReturn([]);
        $response = $this->router($income, $sources)->dispatch(
            'GET',
            '/other-income',
            $this->context([], ['period' => '2098-02', 'basis' => 'received_date'])
        );
        self::assertSame(200, $response->status());
        self::assertStringNotContainsString('action="/other-income/31/void"', $response->body());
        self::assertStringNotContainsString('action="/other-income/31"', $response->body());
    }

    public function testIncomeSourceCreationAndStatusUseTheirContracts(): void
    {
        $incomeService = $this->createMock(OtherIncomeService::class);
        $sourceService = $this->createMock(IncomeSourceService::class);
        $sourceService->expects(self::once())
            ->method('create')
            ->with(self::OWNER_ID, ['name' => 'Consulting'])
            ->willReturn($this->source());
        $sourceService->expects(self::once())
            ->method('setStatus')
            ->with(self::OWNER_ID, '12', 'inactive')
            ->willReturn(new IncomeSource('12', self::OWNER_ID, 'Consulting', 'inactive'));
        $router = $this->router($incomeService, $sourceService);

        $create = $router->dispatch(
            'POST',
            '/income-sources',
            $this->context(['name' => 'Consulting'])
        );
        $status = $router->dispatch(
            'PATCH',
            '/income-sources/12',
            $this->context(['status' => 'inactive'])
        );

        self::assertSame(201, $create->status());
        self::assertSame(200, $status->status());
        self::assertArrayNotHasKey('Location', $status->headers());
        self::assertSame(
            'inactive',
            json_decode($status->body(), true, flags: JSON_THROW_ON_ERROR)['source']['status']
        );
    }

    public function testValidationAndDuplicateSourceErrorsAreExplicit(): void
    {
        $incomeService = $this->createMock(OtherIncomeService::class);
        $sourceService = $this->createMock(IncomeSourceService::class);
        $incomeService->expects(self::once())
            ->method('create')
            ->willThrowException(new OtherIncomeValidationException('received_date', 'Select a valid received date.'));
        $sourceService->expects(self::once())
            ->method('create')
            ->willThrowException(new IncomeSourceConflictException('name', 'This source name already exists.'));
        $router = $this->router($incomeService, $sourceService);

        $invalidIncome = $router->dispatch(
            'POST',
            '/other-income',
            $this->context([])
        );
        $duplicateSource = $router->dispatch(
            'POST',
            '/income-sources',
            $this->context(['name' => 'Consulting'])
        );

        self::assertSame(422, $invalidIncome->status());
        self::assertSame(
            ['error' => ['field' => 'received_date', 'message' => 'Select a valid received date.']],
            json_decode($invalidIncome->body(), true, flags: JSON_THROW_ON_ERROR)
        );
        self::assertSame(409, $duplicateSource->status());
        self::assertSame(
            ['error' => ['field' => 'name', 'message' => 'This source name already exists.']],
            json_decode($duplicateSource->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testMutationRoutesRequireCsrfAndAuthentication(): void
    {
        $incomeService = $this->createMock(OtherIncomeService::class);
        $sourceService = $this->createMock(IncomeSourceService::class);
        $incomeService->expects(self::never())->method('create');
        $sourceService->expects(self::never())->method('create');
        $router = $this->router($incomeService, $sourceService);

        self::assertSame(419, $router->dispatch('POST', '/other-income', ['body' => []])->status());
        self::assertSame(401, $router->dispatch('POST', '/income-sources', [
            'session' => ['csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'body' => ['name' => 'Consulting'],
        ])->status());
    }

    private function router(OtherIncomeService $incomeService, IncomeSourceService $sourceService): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new OtherIncomeController($incomeService, $sourceService))->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function context(array $body, array $query = []): array
    {
        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'csrf_token' => self::CSRF_TOKEN,
            'query' => $query,
            'body' => $body + ['_csrf' => self::CSRF_TOKEN],
        ];
    }

    private function income(bool $changeable = true): IncomeRecord
    {
        return new IncomeRecord(
            '31',
            self::OWNER_ID,
            'other',
            '12',
            '15000',
            '2098-01',
            '2098-02-03',
            'Consulting',
            'Synthetic record.',
            null,
            null,
            null,
            null,
            null,
            [],
            changeable: $changeable
        );
    }

    private function source(): IncomeSource
    {
        return new IncomeSource('12', self::OWNER_ID, 'Consulting', 'active');
    }
}
