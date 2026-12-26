<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryComponent;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Http\Controllers\SalaryController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\SalaryComponentPdo;
use PHPUnit\Framework\TestCase;

final class SalaryContractTest extends TestCase
{
    public function testSalaryCorrectionAndVoidUseAuthenticatedOwner(): void
    {
        $service = $this->createMock(SalaryService::class);
        $body = ['amount' => '80000', 'earning_period' => '2026-05', 'components' => []];
        $service->expects(self::once())->method('correct')->with('42', '12', $body)->willReturn($this->income());
        $service->expects(self::once())->method('void')->with('42', '12')
            ->willThrowException(new HttpException(404, 'The salary record was not found.'));
        $router = $this->router($service);
        self::assertSame(200, $router->dispatch('PUT', '/income/12', $this->context($body))->status());
        self::assertSame(404, $router->dispatch('POST', '/income/12/void', $this->context())->status());
    }

    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testCreateContractSavesSummaryAndComponentsTogether(): void
    {
        $body = [
            'amount' => '80000',
            'earning_period' => '2026-05',
            'received_date' => '2026-05-25',
            'source_name' => 'Synthetic employer',
            'notes' => 'Synthetic salary',
            'components' => [
                ['component_type' => 'base_salary', 'amount' => '100000'],
                ['component_type' => 'income_tax', 'amount' => '-20000'],
            ],
        ];
        $service = $this->createMock(SalaryService::class);
        $service->expects(self::once())
            ->method('create')
            ->with(self::OWNER_ID, $body)
            ->willReturn($this->income('80000', [
                $this->component('base_salary', '100000'),
                $this->component('income_tax', '-20000'),
            ]));

        $response = $this->router($service)->dispatch(
            'POST',
            '/income',
            $this->context($body)
        );

        self::assertSame(201, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('80000', $payload['income']['amount']);
        self::assertSame('80000', $payload['income']['component_reconciliation']['component_total']);
        self::assertSame('/salary?earning_period=2026-05', $response->headers()['Location']);
    }

    public function testComponentContractSupportsLaterSalaryDetail(): void
    {
        $service = $this->createMock(SalaryService::class);
        $service->expects(self::once())
            ->method('addComponent')
            ->with(self::OWNER_ID, '12', [
                'component_type' => 'bonus',
                'amount' => '5000',
                'notes' => 'Synthetic variable pay',
            ])
            ->willReturn($this->income('85000', [
                $this->component('base_salary', '80000'),
                $this->component('bonus', '5000'),
            ]));

        $response = $this->router($service)->dispatch(
            'POST',
            '/income/12/components',
            $this->context([
                'component_type' => 'bonus',
                'amount' => '5000',
                'notes' => 'Synthetic variable pay',
            ])
        );

        self::assertSame(201, $response->status());
        self::assertCount(
            2,
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['income']['components']
        );
    }

    public function testApprovedAndForeignSalaryComponentRequestsAreRejectedWithoutWrites(): void
    {
        $pdo = new SalaryComponentPdo();
        $pdo->review = ['id' => '9', 'owner_id' => '42', 'salary_record_id' => '12',
            'approval_status' => 'approved', 'source_status' => 'deleted'];
        $router = $this->router(new SalaryService(new SalaryRepository(new Database($pdo))));
        $body = ['component_type' => 'bonus', 'amount' => '5000'];
        $before = [$pdo->salary, $pdo->components, $pdo->review];
        $approved = $router->dispatch('POST', '/income/12/components', $this->context($body));
        self::assertSame(409, $approved->status());
        self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review]);
        self::assertCount(2, $pdo->statements);

        $foreign = $this->context($body);
        $foreign['session']['user_id'] = '43';
        $denied = $router->dispatch('POST', '/income/12/components', $foreign);
        $missing = $router->dispatch('POST', '/income/999/components', $this->context($body));
        self::assertSame(404, $denied->status());
        self::assertSame($missing->body(), $denied->body());
        self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review]);
        self::assertCount(4, $pdo->statements);
    }

    public function testSalaryCorrectionAndVoidRejectProtectedAndForeignRecordsWithoutChanges(): void
    {
        $pdo = new SalaryComponentPdo();
        $pdo->review = ['id' => '9', 'owner_id' => '42', 'salary_record_id' => '12',
            'approval_status' => 'approved', 'source_status' => 'deleted'];
        $router = $this->router(new SalaryService(new SalaryRepository(new Database($pdo))));
        $body = ['amount' => '90000', 'earning_period' => '2026-06',
            'components' => [['id' => '1', 'component_type' => 'base_salary', 'amount' => '90000']]];
        $before = [$pdo->salary, $pdo->components, $pdo->review, $pdo->audit];
        self::assertSame(409, $router->dispatch('PUT', '/income/12', $this->context($body))->status());
        self::assertSame(409, $router->dispatch('POST', '/income/12/void', $this->context())->status());
        $foreign = $this->context($body);
        $foreign['session']['user_id'] = '43';
        self::assertSame(404, $router->dispatch('PUT', '/income/12', $foreign)->status());
        $invalid = $body;
        $invalid['components'][0]['amount'] = '80000';
        self::assertSame(422, $router->dispatch('PUT', '/income/12', $this->context($invalid))->status());
        self::assertSame($before, [$pdo->salary, $pdo->components, $pdo->review, $pdo->audit]);
        self::assertSame(0, $pdo->commits);
    }

    public function testManualSalaryComponentRequestPersistsTheAdditionalDetail(): void
    {
        $pdo = new SalaryComponentPdo();
        $router = $this->router(new SalaryService(new SalaryRepository(new Database($pdo))));
        $response = $router->dispatch('POST', '/income/12/components', $this->context([
            'component_type' => 'bonus', 'amount' => '5000',
        ]));
        self::assertSame(201, $response->status());
        $income = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['income'];
        self::assertSame('80000', $income['amount']);
        self::assertSame('85000', $income['component_reconciliation']['component_total']);
        self::assertCount(2, $pdo->components);
        self::assertNull($pdo->review);
    }

    public function testReviewRouteShowsSalaryAndComponentMismatch(): void
    {
        $service = $this->createMock(SalaryService::class);
        $service->expects(self::once())
            ->method('findForPeriod')
            ->with(self::OWNER_ID, '2026-05')
            ->willReturn([$this->income('80000', [
                $this->component('base_salary', '100000'),
                $this->component('income_tax', '-19000'),
            ])]);

        $response = $this->router($service)->dispatch(
            'GET',
            '/salary?earning_period=2026-05',
            $this->context([], ['earning_period' => '2026-05'])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('component total', $response->body());
        self::assertStringContainsString('Mismatch to review', $response->body());
        self::assertStringContainsString('action="/income/12"', $response->body());
        self::assertStringContainsString('data-salary-correction', $response->body());
        self::assertStringContainsString('action="/income/12/void"', $response->body());
        self::assertStringContainsString('data-component-id', $response->body());
    }

    public function testProtectedSalaryDoesNotOfferCorrectionOrVoidControls(): void
    {
        $service = $this->createMock(SalaryService::class);
        $service->method('findForPeriod')->willReturn([$this->income('80000', [], false)]);
        $response = $this->router($service)->dispatch('GET', '/salary', $this->context([], ['earning_period' => '2026-05']));
        self::assertSame(200, $response->status());
        self::assertStringNotContainsString('action="/income/12/void"', $response->body());
        self::assertStringNotContainsString('data-salary-correction', $response->body());
        self::assertStringNotContainsString('action="/income/12/components"', $response->body());
    }

    public function testValidationContractReturnsFieldAssociatedError(): void
    {
        $service = $this->createMock(SalaryService::class);
        $service->expects(self::once())
            ->method('create')
            ->willThrowException(new SalaryValidationException('amount', 'Enter a whole-rupiah amount.'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/income',
            $this->context(['amount' => '1.5'])
        );

        self::assertSame(422, $response->status());
        self::assertSame(
            ['error' => ['field' => 'amount', 'message' => 'Enter a whole-rupiah amount.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    private function router(SalaryService $service): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new SalaryController($service))->registerRoutes($router);

        return $router;
    }

    private function context(array $body = [], array $query = []): array
    {
        $body['_csrf'] = self::CSRF_TOKEN;

        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_token' => self::CSRF_TOKEN,
            'csrf_request_token' => self::CSRF_TOKEN,
            'body' => $body,
            'query' => $query,
        ];
    }

    private function income(string $amount = '80000', array $components = [], bool $changeable = true): IncomeRecord
    {
        return new IncomeRecord(
            id: '12',
            ownerId: self::OWNER_ID,
            incomeType: 'salary',
            sourceId: null,
            amount: $amount,
            earningPeriod: '2026-05',
            receivedDate: '2026-05-25',
            sourceName: 'Synthetic employer',
            notes: null,
            fiscalYear: null,
            fiscalQuarter: null,
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: $components,
            changeable: $changeable
        );
    }

    private function component(string $type, string $amount): SalaryComponent
    {
        return new SalaryComponent(
            id: '1',
            ownerId: self::OWNER_ID,
            incomeRecordId: '12',
            componentType: $type,
            amount: $amount,
            notes: null,
            seedSourceKey: null,
            seedPayloadHash: null
        );
    }
}
