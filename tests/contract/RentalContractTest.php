<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Rentals\RentalService;
use FinTrack\Domain\Rentals\RentalProperty;
use FinTrack\Domain\Rentals\RentalTenant;
use FinTrack\Domain\Rentals\RentalLease;
use FinTrack\Domain\Rentals\RentalVacancy;
use FinTrack\Domain\Rentals\RentalCharge;
use FinTrack\Domain\Rentals\RentalPayment;
use FinTrack\Domain\Rentals\RentalDeposit;
use FinTrack\Domain\Rentals\RentalDepositMovement;
use FinTrack\Domain\Rentals\RentalCost;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Controllers\RentalController;
use FinTrack\Http\Router;
use FinTrack\Persistence\RentalRepository;
use PHPUnit\Framework\TestCase;

final class RentalContractTest extends TestCase
{
    public function testArchiveAndChargeCancellationUseAuthenticatedOwnerAndSurfaceConflicts(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('archiveProperty')->with('42', '7')
            ->willReturn(new RentalProperty('7', '42', 'house', 'House', 'vacant', null, 'archived'));
        $response = $this->router($repository)->dispatch('POST', '/rentals/properties/7/archive', $this->writeContext([]));
        self::assertSame(200, $response->status());
        self::assertSame('archived', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['record']['archivalStatus']);
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('changeCharge')->with('42', '7', '9', null, null)
            ->willThrowException(new \FinTrack\Support\HttpException(409, 'Linked charge.'));
        $response = $this->router($repository)->dispatch('POST', '/rentals/7/charges/9/cancel', $this->writeContext([]));
        self::assertSame(409, $response->status());

        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('changeCost')->with('42', '7', '11', null)
            ->willReturn(new RentalCost('11', '42', '7', 'Repairs', '100', '2026-03-01', null, null, null));
        $response = $this->router($repository)->dispatch('POST', '/rentals/7/costs/11/cancel', $this->writeContext([]));
        self::assertSame(200, $response->status());
        self::assertSame('cancelled', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['record']['status']);
    }

    public function testReportUsesAuthenticatedOwner(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('findReportRows')->with('42')->willReturn($this->emptyRows());
        $response = $this->router($repository)->dispatch('GET', '/rentals/reports', [
            'session' => ['user_id' => '42'],
            'query' => ['start_date' => '2026-04-01', 'end_date' => '2026-04-30', 'owner_id' => '43'],
        ]);
        self::assertSame(200, $response->status());
        self::assertSame('0', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['combined']['net_cash_flow']);
    }

    public function testRentalCorrectionRoutesValidateAndSurfaceProtectedOrMissingRecords(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('changeCharge')
            ->with('42', '7', '9', '2027-01-01', '1200')
            ->willReturn(new RentalCharge('9', '42', '7', '8', '2027-01-01', '1200'));
        $repository->expects(self::once())->method('changeCost')
            ->with('42', '7', '11', ['category' => 'Repair', 'amount' => '500', 'incurred_date' => '2026-03-01', 'notes' => null])
            ->willThrowException(new \FinTrack\Support\HttpException(409, 'Linked cost.'));
        $repository->expects(self::once())->method('changeDeposit')
            ->with('42', '7', '999', null, null)
            ->willThrowException(new \FinTrack\Support\HttpException(404, 'Deposit not found.'));
        $router = $this->router($repository);
        self::assertSame(200, $router->dispatch('PUT', '/rentals/7/charges/9', $this->writeContext(['due_date' => '2027-01-01', 'amount_due' => '1200']))->status());
        self::assertSame(409, $router->dispatch('PUT', '/rentals/7/costs/11', $this->writeContext(['category' => 'Repair', 'amount' => '500', 'incurred_date' => '2026-03-01']))->status());
        self::assertSame(404, $router->dispatch('POST', '/rentals/7/deposits/999/cancel', $this->writeContext([]))->status());
        self::assertSame(422, $router->dispatch('PUT', '/rentals/7/charges/9', $this->writeContext(['due_date' => '2027-01-01']))->status());
    }

    public function testReportRequiresAuthenticationAndValidPeriod(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::never())->method('findReportRows');
        $router = $this->router($repository);
        self::assertSame(401, $router->dispatch('GET', '/rentals/reports', ['query' => []])->status());
        self::assertSame(422, $router->dispatch('GET', '/rentals/reports', [
            'session' => ['user_id' => '42'],
            'query' => ['start_date' => 'invalid', 'end_date' => '2026-04-30'],
        ])->status());
    }

    public function testForeignPropertyReportIsNotDisclosed(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->willReturn($this->emptyRows());
        $response = $this->router($repository)->dispatch('GET', '/rentals/reports', [
            'session' => ['user_id' => '42'],
            'query' => ['start_date' => '2026-04-01', 'end_date' => '2026-04-30', 'property_id' => '99'],
        ]);
        self::assertSame(404, $response->status());
    }

    public function testWriteRoutesUseTheAuthenticatedOwner(): void
    {
        $cases = [
            ['POST', '/rentals/properties', ['property_type' => 'house', 'name' => 'House', 'occupancy_status' => 'vacant'],
                'createProperty', ['42', 'house', 'House', 'vacant', null], new RentalProperty('7', '42', 'house', 'House', 'vacant')],
            ['PATCH', '/rentals/properties/7', ['name' => 'House', 'occupancy_status' => 'occupied'],
                'updateProperty', ['42', '7', 'House', 'occupied', null], new RentalProperty('7', '42', 'house', 'House', 'occupied')],
            ['POST', '/rentals/tenants', ['alias' => 'Tenant A'],
                'createTenant', ['42', 'Tenant A'], new RentalTenant('3', '42', 'Tenant A')],
            ['DELETE', '/rentals/tenants/3/alias', [], 'clearTenantAlias', ['42', '3'], new RentalTenant('3', '42', null)],
            ['POST', '/rentals/7/leases', ['tenant_id' => '3', 'start_date' => '2026-03-01', 'rent_amount' => '1000', 'payment_frequency' => 'monthly', 'status' => 'active'],
                'createLease', ['42', '7', '3', '2026-03-01', null, '1000', 'monthly', 'active', null], new RentalLease('8', '42', '7', '3', '2026-03-01', null, '1000', 'monthly', 'active')],
            ['POST', '/rentals/7/vacancies', ['start_date' => '2026-03-01'],
                'createVacancy', ['42', '7', '2026-03-01', null], new RentalVacancy('4', '42', '7', '2026-03-01', null)],
            ['POST', '/rentals/7/charges', ['lease_id' => '8', 'due_date' => '2026-03-01', 'amount_due' => '1000'],
                'createCharge', ['42', '7', '8', '2026-03-01', '1000'], new RentalCharge('9', '42', '7', '8', '2026-03-01', '1000')],
            ['POST', '/rentals/7/charges/9/payments', ['amount' => '100', 'received_date' => '2026-03-02', 'unallocated' => true],
                'recordNewRentPayment', ['42', '7', '9', '100', '2026-03-02', null, true], new RentalPayment('1', '42', '7', '9', '100', '2026-03-02', '21', '31')],
            ['POST', '/rentals/7/deposits', ['lease_id' => '8', 'amount' => '1000'],
                'createDeposit', ['42', '7', '8', '1000', null], new RentalDeposit('5', '42', '7', '8', '1000')],
            ['PUT', '/rentals/7/deposits/5', ['amount' => '1200'],
                'changeDeposit', ['42', '7', '5', '1200', null], new RentalDeposit('5', '42', '7', '8', '1200')],
            ['POST', '/rentals/7/deposits/5/movements', ['direction' => 'receipt', 'amount' => '1000', 'date' => '2026-03-02', 'unallocated' => true],
                'recordNewDepositMovement', ['42', '7', '5', 'receipt', '1000', '2026-03-02', null, true], new RentalDepositMovement('1', '42', '7', '5', 'receipt', '1000', '2026-03-02', '31')],
            ['POST', '/rentals/7/costs', ['category' => 'Repairs', 'amount' => '1000', 'incurred_date' => '2026-03-01'],
                'createCost', ['42', '7', 'Repairs', '1000', '2026-03-01', null, null, null, null, false, [], null], new RentalCost('1', '42', '7', 'Repairs', '1000', '2026-03-01', null, null, null)],
        ];
        foreach ($cases as [$method, $path, $body, $repositoryMethod, $arguments, $entity]) {
            $repository = $this->createMock(RentalRepository::class);
            $repository->expects(self::once())->method($repositoryMethod)->with(...$arguments)->willReturn($entity);
            $response = $this->router($repository)->dispatch($method, $path, $this->writeContext($body));
            self::assertSame($method === 'POST' ? 201 : 200, $response->status(), $path);
            if (($body['unallocated'] ?? false) === true) {
                self::assertStringContainsString('do not change an account balance', $response->body());
            }
        }
    }

    public function testWritesRejectOwnerInjectionAndMissingCsrfBeforeCallingRepository(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::never())->method('createTenant');
        $router = $this->router($repository);
        $context = $this->writeContext(['alias' => 'Tenant A', 'owner_id' => '43']);
        self::assertSame(422, $router->dispatch('POST', '/rentals/tenants', $context)->status());
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/rentals/tenants', $context)->status());
    }

    public function testDepositCancellationUsesAuthenticatedOwner(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('changeDeposit')
            ->with('42', '7', '5', null, null)
            ->willReturn(new RentalDeposit('5', '42', '7', '8', '1000'));
        $response = $this->router($repository)->dispatch('POST', '/rentals/7/deposits/5/cancel', $this->writeContext([]));
        self::assertSame(200, $response->status());
    }

    public function testLeaseUpdatesAndLinkedPaymentsUseOwnedIdentifiers(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('updateLease')
            ->with('42', '7', '8', '3', '2026-03-01', null, '1000', 'monthly', 'active', null)
            ->willReturn(new RentalLease('8', '42', '7', '3', '2026-03-01', null, '1000', 'monthly', 'active'));
        $response = $this->router($repository)->dispatch('POST', '/rentals/7/leases', $this->writeContext([
            'lease_id' => '8', 'tenant_id' => '3', 'start_date' => '2026-03-01',
            'rent_amount' => '1000', 'payment_frequency' => 'monthly', 'status' => 'active',
        ]));
        self::assertSame(200, $response->status());

        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('recordLinkedRentPayment')
            ->with('42', '7', '9', '100', '2026-03-02', '21', '31')
            ->willReturn(new RentalPayment('1', '42', '7', '9', '100', '2026-03-02', '21', '31'));
        $response = $this->router($repository)->dispatch('POST', '/rentals/7/charges/9/payments', $this->writeContext([
            'amount' => '100', 'received_date' => '2026-03-02', 'income_record_id' => '21', 'transaction_id' => '31',
        ]));
        self::assertSame(201, $response->status());
    }

    public function testLinkedDepositAndAmbiguousAccountChoice(): void
    {
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('recordLinkedDepositMovement')
            ->with('42', '7', '5', 'refund', '100', '2026-03-02', '31')
            ->willReturn(new RentalDepositMovement('1', '42', '7', '5', 'refund', '100', '2026-03-02', '31'));
        $router = $this->router($repository);
        $body = ['direction' => 'refund', 'amount' => '100', 'date' => '2026-03-02', 'transaction_id' => '31'];
        self::assertSame(201, $router->dispatch('POST', '/rentals/7/deposits/5/movements', $this->writeContext($body))->status());
        $body['unallocated'] = true;
        self::assertSame(422, $router->dispatch('POST', '/rentals/7/deposits/5/movements', $this->writeContext($body))->status());
    }

    public function testRentalPageEscapesContentAndIncludesAccountWarning(): void
    {
        $rows = $this->emptyRows();
        $rows['properties'][] = [
            'id' => '7', 'owner_id' => '42', 'property_type' => 'house', 'name' => '<script>House</script>',
            'occupancy_status' => 'vacant', 'notes' => null,
        ];
        $repository = $this->createMock(RentalRepository::class);
        $repository->expects(self::once())->method('findReportRows')->with('42')->willReturn($rows);
        $bills = $this->createMock(BillService::class);
        $bills->expects(self::once())->method('findPaymentAccounts')->with('42')->willReturn([]);
        $response = $this->router($repository, $bills)->dispatch('GET', '/rentals', $this->writeContext([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('&lt;script&gt;House&lt;/script&gt;', $response->body());
        self::assertStringNotContainsString('<script>House</script>', $response->body());
        self::assertStringContainsString('Unallocated movements do not change an account balance.', $response->body());
        self::assertStringContainsString('name="_csrf"', $response->body());
        self::assertStringContainsString('aria-current="page"', $response->body());
        self::assertStringContainsString('action="/rentals/properties/7/archive"', $response->body());
    }

    public function testRentalPageLabelsOnlyUnallocatedPayments(): void
    {
        $rows = $this->emptyRows();
        $rows['properties'][] = [
            'id' => '7', 'owner_id' => '42', 'property_type' => 'house', 'name' => 'House',
            'occupancy_status' => 'occupied', 'notes' => null,
        ];
        $rows['charges'][] = [
            'id' => '9', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '3',
            'due_date' => '2026-12-01', 'amount_due' => '1000', 'status' => 'unpaid',
        ];
        $rows['payments'] = [
            [
                'id' => '1', 'owner_id' => '42', 'property_id' => '7', 'charge_id' => '9',
                'amount' => '600', 'movement_date' => '2026-12-10', 'income_record_id' => '21',
                'transaction_id' => '31', 'account_id' => null,
            ],
            [
                'id' => '2', 'owner_id' => '42', 'property_id' => '7', 'charge_id' => '9',
                'amount' => '200', 'movement_date' => '2026-12-11', 'income_record_id' => '22',
                'transaction_id' => '32', 'account_id' => '4',
            ],
        ];
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->with('42')->willReturn($rows);
        $context = $this->writeContext([]);
        $context['query'] = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $response = $this->router($repository)->dispatch('GET', '/rentals', $context);

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Received 600 on 2026-12-10 - Unallocated</li>', $response->body());
        self::assertStringContainsString('Received 200 on 2026-12-11</li>', $response->body());
        self::assertStringNotContainsString('action="/rentals/7/charges/9/cancel"', $response->body());
        self::assertStringNotContainsString('action="/rentals/properties/7/archive"', $response->body());
    }

    public function testRentalPageExposesOnlyEligibleDraftActions(): void
    {
        $rows = $this->emptyRows();
        $rows['properties'][] = ['id' => '7', 'owner_id' => '42', 'property_type' => 'house', 'name' => 'House',
            'occupancy_status' => 'vacant', 'archival_status' => 'active', 'notes' => null];
        $rows['charges'][] = ['id' => '9', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '8',
            'due_date' => '2026-12-01', 'amount_due' => '1000', 'status' => 'unpaid', 'paid_amount' => '0'];
        $rows['deposits'][] = ['id' => '5', 'owner_id' => '42', 'property_id' => '7', 'lease_id' => '8',
            'amount' => '1000', 'status' => 'pending', 'notes' => null];
        $rows['costs'][] = ['id' => '11', 'owner_id' => '42', 'property_id' => '7', 'category' => 'Repair',
            'amount' => '200', 'incurred_date' => '2026-12-02', 'paid_date' => null, 'transaction_id' => null,
            'bill_id' => null, 'record_status' => 'active', 'notes' => null];
        $repository = $this->createMock(RentalRepository::class);
        $repository->method('findReportRows')->with('42')->willReturn($rows);
        $context = $this->writeContext([]);
        $context['query'] = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $response = $this->router($repository)->dispatch('GET', '/rentals', $context);
        self::assertSame(200, $response->status());
        foreach (['/rentals/7/charges/9', '/rentals/7/charges/9/cancel', '/rentals/7/deposits/5',
            '/rentals/7/deposits/5/cancel', '/rentals/7/costs/11', '/rentals/7/costs/11/cancel'] as $action) {
            self::assertStringContainsString('action="' . $action . '"', $response->body());
        }
        self::assertStringContainsString('data-confirm=', $response->body());
    }

    private function writeContext(array $body): array
    {
        $token = str_repeat('a', 64);
        return [
            'session' => ['user_id' => '42', 'csrf_token' => $token],
            'csrf_request_token' => $token,
            'body' => $body,
        ];
    }

    private function router(RentalRepository $repository, ?BillService $bills = null): Router
    {
        $router = new Router();
        (new RentalController(new RentalService($repository), new AuthMiddleware(), $bills ?? $this->createMock(BillService::class)))->registerRoutes($router);
        return $router;
    }

    private function emptyRows(): array
    {
        return [
            'properties' => [], 'tenants' => [], 'leases' => [], 'vacancies' => [], 'charges' => [],
            'payments' => [], 'deposits' => [], 'deposit_movements' => [], 'costs' => [], 'allocations' => [],
        ];
    }
}
