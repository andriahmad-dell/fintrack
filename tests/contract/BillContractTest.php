<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\Bill;
use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\BillSeries;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\BillValidationException;
use FinTrack\Http\Controllers\BillController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use PHPUnit\Framework\TestCase;

final class BillContractTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testOneTimeBillCreationDoesNotRequireSettlementFields(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::once())
            ->method('createOneTime')
            ->with(self::OWNER_ID, [
                'name' => 'Electricity',
                'category' => 'Utilities',
                'due_date' => '2098-01-31',
                'notes' => null,
            ])
            ->willReturn($this->bill());

        $response = $this->router($service)->dispatch(
            'POST',
            '/bills',
            $this->context([
                'name' => 'Electricity',
                'category' => 'Utilities',
                'due_date' => '2098-01-31',
                'notes' => null,
            ])
        );

        self::assertSame(201, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('2098-01-31', $payload['bill']['due_date']);
        self::assertNull($payload['bill']['paid_date']);
        self::assertNull($payload['bill']['actual_amount']);
    }

    public function testOccurrenceApprovalRequiresAndUsesExpectedDueDate(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::once())
            ->method('approveNextOccurrence')
            ->with(self::OWNER_ID, '12', '2098-01-31')
            ->willReturn($this->bill('31', '12', 'monthly'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/bill-series/12/occurrences',
            $this->context(['expected_due_date' => '2098-01-31'])
        );

        self::assertSame(201, $response->status());
        self::assertSame(
            '2098-01-31',
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['bill']['due_date']
        );
    }

    public function testRecurringSeriesCanBeCreatedUpdatedAndPaused(): void
    {
        $service = $this->createMock(BillService::class);
        $series = $this->series();
        $service->expects(self::once())
            ->method('createSeries')
            ->with(self::OWNER_ID, [
                'name' => 'Rent',
                'category' => 'Housing',
                'recurrence' => 'monthly',
                'anchor_due_date' => '2098-01-31',
                'notes' => null,
            ])
            ->willReturn($series);
        $createResponse = $this->router($service)->dispatch(
            'POST',
            '/bill-series',
            $this->context([
                'name' => 'Rent',
                'category' => 'Housing',
                'recurrence' => 'monthly',
                'anchor_due_date' => '2098-01-31',
                'notes' => null,
            ])
        );

        self::assertSame(201, $createResponse->status());

        $updateService = $this->createMock(BillService::class);
        $updateService->expects(self::once())
            ->method('updateSeries')
            ->with(self::OWNER_ID, '12', [
                'name' => 'Rent updated',
                'category' => 'Housing',
                'recurrence' => 'quarterly',
                'next_due_date' => '2098-03-15',
                'notes' => null,
            ])
            ->willReturn($this->series('quarterly', '2098-03-15'));
        $updateResponse = $this->router($updateService)->dispatch(
            'PUT',
            '/bill-series/12',
            $this->context([
                'name' => 'Rent updated',
                'category' => 'Housing',
                'recurrence' => 'quarterly',
                'next_due_date' => '2098-03-15',
                'notes' => null,
            ])
        );
        self::assertSame(200, $updateResponse->status());

        $statusService = $this->createMock(BillService::class);
        $statusService->expects(self::once())
            ->method('setSeriesStatus')
            ->with(self::OWNER_ID, '12', 'paused')
            ->willReturn($this->series('monthly', '2098-01-31', 'paused'));
        $statusResponse = $this->router($statusService)->dispatch(
            'POST',
            '/bill-series/12/status',
            $this->context(['status' => 'paused'])
        );
        self::assertSame(200, $statusResponse->status());
    }

    public function testSettlementConflictDoesNotLookLikeSuccess(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::once())
            ->method('settle')
            ->with(self::OWNER_ID, '31', [
                'actual_amount' => '12500',
                'paid_date' => '2098-02-03',
            ])
            ->willThrowException(new BillConflictException('status', 'This bill has already been settled.'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/bills/31/settlements',
            $this->context([
                'actual_amount' => '12500',
                'paid_date' => '2098-02-03',
            ])
        );

        self::assertSame(409, $response->status());
        self::assertSame(
            ['error' => [
                'field' => 'status',
                'message' => 'This bill has already been settled.',
            ]],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testValidationErrorsAreFieldAssociated(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::once())
            ->method('createOneTime')
            ->willThrowException(new BillValidationException('due_date', 'Select a valid due date.'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/bills',
            $this->context(['due_date' => '2098-02-30'])
        );

        self::assertSame(422, $response->status());
        self::assertSame(
            ['error' => ['field' => 'due_date', 'message' => 'Select a valid due date.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testReviewRouteRendersTheBillReviewScreen(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::once())
            ->method('findForMonth')
            ->with(self::OWNER_ID, '2098-02')
            ->willReturn([$this->bill()]);
        $service->expects(self::once())->method('findSeries')->with(self::OWNER_ID)->willReturn([]);
        $service->expects(self::once())->method('findPaymentAccounts')->with(self::OWNER_ID)->willReturn([]);

        $response = $this->router($service)->dispatch(
            'GET',
            '/bills?month=2098-02',
            $this->context([], ['month' => '2098-02'])
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Bills due or paid in 2098-02', $response->body());
        self::assertStringContainsString('Electricity', $response->body());
        self::assertStringContainsString('Settle bill', $response->body());
    }

    public function testMutationRoutesRequireCsrfToken(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::never())->method('createOneTime');
        $response = $this->router($service)->dispatch('POST', '/bills', [
            'body' => ['name' => 'Electricity'],
        ]);

        self::assertSame(419, $response->status());
    }

    public function testMutationRoutesRequireAnAuthenticatedOwner(): void
    {
        $service = $this->createMock(BillService::class);
        $service->expects(self::never())->method('createOneTime');
        $response = $this->router($service)->dispatch('POST', '/bills', [
            'session' => ['csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'body' => ['name' => 'Electricity'],
        ]);

        self::assertSame(401, $response->status());
    }

    private function router(BillService $service): Router
    {
        $controller = new BillController($service);
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        $controller->registerRoutes($router);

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

    private function bill(string $id = '31', ?string $seriesId = null, string $recurrence = 'one_time'): Bill
    {
        return new Bill(
            id: $id,
            ownerId: self::OWNER_ID,
            seriesId: $seriesId,
            name: 'Electricity',
            category: 'Utilities',
            recurrence: $recurrence,
            status: 'unpaid',
            dueDate: '2098-01-31',
            paidDate: null,
            actualAmount: null,
            paymentAccountId: null,
            paymentMethod: null,
            transactionId: null,
            notes: null
        );
    }

    private function series(
        string $recurrence = 'monthly',
        string $nextDueDate = '2098-01-31',
        string $status = 'active'
    ): BillSeries {
        return new BillSeries(
            id: '12',
            ownerId: self::OWNER_ID,
            name: 'Rent',
            category: 'Housing',
            recurrence: $recurrence,
            status: $status,
            anchorDueDate: $nextDueDate,
            anchorDay: (int) substr($nextDueDate, 8, 2),
            nextDueDate: $nextDueDate,
            notes: null
        );
    }
}
