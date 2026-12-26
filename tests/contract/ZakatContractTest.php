<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Zakat\ZakatEstimate;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Controllers\ZakatController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\ZakatRepository;
use PHPUnit\Framework\TestCase;

final class ZakatContractTest extends TestCase
{
    public function testSettingsAreOwnerScopedAndProtectedByCsrf(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->expects(self::once())->method('saveSettings')->with('42', self::callback(
            static fn (array $settings): bool => $settings['salary_rate'] === '3' && $settings['basis'] === 'received_date'
        ));
        $router = $this->router($repository);
        $input = ['salary_rate' => '3', 'rental_rate' => '5', 'custom_rate' => '', 'basis' => 'received_date', 'threshold' => '0', 'deduction' => '0'];
        self::assertSame(200, $router->dispatch('POST', '/zakat/settings', $this->context($input))->status());
        self::assertSame(422, $router->dispatch('POST', '/zakat/settings', $this->context($input + ['owner_id' => '43']))->status());
        $context = $this->context($input);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/zakat/settings', $context)->status());
        $context = $this->context($input);
        unset($context['session']['user_id']);
        self::assertSame(401, $router->dispatch('POST', '/zakat/settings', $context)->status());
    }

    public function testEstimateEndpointRejectsMissingSelectionsAndForeignSources(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->method('sources')->willReturn([]);
        $repository->expects(self::never())->method('saveEstimate');
        $router = $this->router($repository);
        $response = $router->dispatch('POST', '/zakat/estimates', $this->context(['period' => '2026-05', 'basis' => 'earning_period', 'sources' => []]));
        self::assertSame(422, $response->status());
        self::assertStringContainsString('Select at least one', $response->body());
        $response = $router->dispatch('POST', '/zakat/estimates', $this->context([
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:99', 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
        ]));
        self::assertSame(422, $response->status());
        self::assertStringContainsString('your identified income sources', $response->body());
    }

    public function testEstimatePageDisplaysDisclosureBreakdownAndPaymentTotals(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $estimate = new ZakatEstimate('1', '42', '2026-05', [[
            'id' => 'source:7', 'kind' => 'salary', 'label' => '<salary>', 'amount' => '1000',
            'deduction' => '0', 'threshold' => '0', 'rate' => '2.5', 'net' => '1000', 'result' => '25',
            'records' => [['id' => '7', 'amount' => '1000', 'earning_period' => '2026-05', 'received_date' => '2026-05-01']],
        ]], ['basis' => 'earning_period'], 'Amount times rate', '25', [
            'as_of' => '2026-05-01', 'paid' => '5', 'payments' => [['id' => '1', 'date' => '2026-05-01', 'amount' => '5']],
        ], 'current');
        $repository->method('current')->with('42', '2026-05')->willReturn($estimate);
        $repository->method('estimates')->with('42', '2026-05')->willReturn([$estimate]);
        $router = $this->router($repository);
        $context = $this->context([]);
        $context['query'] = ['period' => '2026-05', 'basis' => 'earning_period'];
        $response = $router->dispatch('GET', '/zakat', $context);
        self::assertSame(200, $response->status());
        self::assertStringContainsString('not a religious ruling', $response->body());
        self::assertStringContainsString('&lt;salary&gt;', $response->body());
        self::assertStringNotContainsString('<salary>', $response->body());
        self::assertStringContainsString('Amount times rate', $response->body());
        self::assertStringContainsString('Payments applied when generated', $response->body());
        self::assertStringContainsString('Remaining', $response->body());
        self::assertStringContainsString('name="viewport"', $response->body());
        self::assertStringContainsString('type="month"', $response->body());
    }

    public function testEstimateResponseContainsFormulaInputsAndReconciliation(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->method('sources')->willReturn([$this->row('salary')]);
        $repository->method('saveEstimate')->willReturnCallback(static fn (
            string $owner,
            string $period,
            array $sources,
            array $assumptions,
            string $formula,
            string $result,
            array $payments
        ): ZakatEstimate => new ZakatEstimate('1', $owner, $period, $sources, $assumptions, $formula, $result, $payments, 'current'));
        $response = $this->router($repository)->dispatch('POST', '/zakat/estimates', $this->context([
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:7', 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
        ]));
        self::assertSame(201, $response->status());
        $payload = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('25', $payload['estimate']['result']);
        self::assertSame('source:7', $payload['estimate']['source_breakdown'][0]['id']);
        self::assertSame('earning_period', $payload['estimate']['assumptions']['basis']);
        self::assertSame('0', $payload['reconciliation']['paid']);
        self::assertArrayHasKey('formula', $payload['estimate']);
        self::assertArrayHasKey('prior_payments_applied', $payload['estimate']);
        self::assertStringContainsString('not a religious ruling', $payload['disclosure']);
    }

    public function testEstimateEndpointRejectsAnUnselectedRate(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->method('sources')->willReturn([$this->row('other')]);
        $repository->expects(self::never())->method('saveEstimate');
        $response = $this->router($repository)->dispatch('POST', '/zakat/estimates', $this->context([
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:7', 'rate' => '', 'threshold' => '0', 'deduction' => '0']],
        ]));
        self::assertSame(422, $response->status());
        self::assertStringContainsString('percentage', $response->body());
    }

    public function testSourceAssignmentIsOwnerScopedAndRequiresCsrf(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->expects(self::once())->method('assignSource')->with('42', '7', '8');
        $router = $this->router($repository);
        $body = ['income_id' => '7', 'source_id' => '8'];
        self::assertSame(200, $router->dispatch('POST', '/zakat/source-assignments', $this->context($body))->status());
        self::assertSame(422, $router->dispatch('POST', '/zakat/source-assignments', $this->context($body + ['owner_id' => '43']))->status());
        $context = $this->context($body);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/zakat/source-assignments', $context)->status());
    }

    public function testUnassignedIncomeCannotBeSelectedUntilAnOwnerScopedSourceIsAssigned(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $unassigned = $this->row('salary');
        $unassigned['original_source_id'] = null;
        $unassigned['resolved_source_id'] = null;
        $repository->method('sources')->willReturn([$unassigned]);
        $repository->method('sourceOptions')->with('42')->willReturn([['id' => '8', 'name' => '<em>Employer</em>']]);
        $context = $this->context([]);
        $context['query'] = ['period' => '2026-05', 'basis' => 'earning_period'];
        $response = $this->router($repository)->dispatch('GET', '/zakat', $context);
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Assign an income source below before estimating', $response->body());
        self::assertStringContainsString('data-zakat-form="assignment"', $response->body());
        self::assertStringNotContainsString('data-zakat-selected', $response->body());
        self::assertStringContainsString('&lt;em&gt;Employer&lt;/em&gt;', $response->body());
    }

    public function testMixedSourceDoesNotAssumeAConfiguredDefaultRate(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $other = $this->row('other');
        $other['id'] = '8';
        $repository->method('sources')->willReturn([$this->row('salary'), $other]);
        $context = $this->context([]);
        $context['query'] = ['period' => '2026-05', 'basis' => 'earning_period'];
        $response = $this->router($repository)->dispatch('GET', '/zakat', $context);
        self::assertSame(200, $response->status());
        self::assertStringContainsString('(mixed)', $response->body());
        self::assertStringContainsString('data-zakat-rate inputmode="decimal" value=""', $response->body());
    }

    /** @return array<string, mixed> */
    private function row(string $kind): array
    {
        return [
            'id' => '7', 'income_type' => $kind, 'amount' => '1000', 'label' => 'Synthetic',
            'earning_period' => '2026-05', 'received_date' => '2026-05-01',
            'original_source_id' => '7', 'resolved_source_id' => '7', 'rental_label' => null,
            'movement_property_id' => null, 'first_charge_property_id' => null, 'last_charge_property_id' => null,
        ];
    }

    private function router(ZakatRepository $repository): Router
    {
        $contributions = $this->createMock(ContributionService::class);
        $contributions->method('findAll')->willReturn([]);
        $router = new Router();
        (new ZakatController(new ZakatWorkflowService($repository, $contributions), new AuthMiddleware()))->registerRoutes($router);
        return $router;
    }

    /** @param array<string, mixed> $body
     *  @return array<string, mixed>
     */
    private function context(array $body): array
    {
        $token = str_repeat('a', 64);
        return ['session' => ['user_id' => '42', 'csrf_token' => $token], 'csrf_request_token' => $token, 'body' => $body];
    }
}
