<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Controllers\ContributionController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class ContributionContractTest extends TestCase
{
    public function testCreateCorrectAndDeleteUseAuthenticatedOwner(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $record = new Contribution('7', '42', 'zakat', '100', '2026-01-02', null, '5', 'created');
        $repository->expects(self::once())->method('create')
            ->with('42', self::callback(static fn (array $values): bool => $values['amount'] === '100'), null, null)
            ->willReturn($record);
        $repository->expects(self::once())->method('correct')->with('42', '7', self::isType('array'))
            ->willReturn(['record' => $record->toArray(), 'effect' => 'The linked expense was updated.']);
        $repository->expects(self::once())->method('delete')->with('42', '7')
            ->willReturn(['effect' => 'The contribution-created expense was voided.']);
        $router = $this->router($repository);
        $body = ['category' => 'zakat', 'amount' => '100', 'date' => '2026-01-02'];
        self::assertSame(201, $router->dispatch('POST', '/contributions', $this->context($body + ['unallocated' => true]))->status());
        self::assertSame(200, $router->dispatch('PUT', '/records/7', $this->context($body, ['record_type' => 'contribution']))->status());
        $response = $router->dispatch('DELETE', '/records/7', $this->context([], ['record_type' => 'contribution']));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('voided', $response->body());
    }

    public function testRejectsOwnerInjectionAmbiguousMovementAndMissingCsrf(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::never())->method('create');
        $router = $this->router($repository);
        $body = ['category' => 'zakat', 'amount' => '100', 'date' => '2026-01-02', 'unallocated' => true];
        self::assertSame(422, $router->dispatch('POST', '/contributions', $this->context($body + ['owner_id' => '43']))->status());
        self::assertSame(422, $router->dispatch('POST', '/contributions', $this->context($body + ['transaction_id' => '9']))->status());
        $context = $this->context($body);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/contributions', $context)->status());
        self::assertSame(422, $router->dispatch('DELETE', '/records/7', $this->context([]))->status());
        self::assertSame(401, $router->dispatch('GET', '/contributions', [])->status());
    }

    public function testForeignRecordIsNotDisclosed(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::once())->method('delete')->with('42', '99')
            ->willThrowException(new HttpException(404, 'The contribution was not found.'));
        $response = $this->router($repository)->dispatch('DELETE', '/records/99', $this->context([], ['record_type' => 'contribution']));
        self::assertSame(404, $response->status());
    }

    public function testLinkingExistingExpenseUsesOwnerAndDoesNotCreateAnotherMovement(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::once())->method('create')
            ->with('42', self::callback(static fn (array $values): bool => $values['amount'] === '100'), null, '5')
            ->willReturn(new Contribution('7', '42', 'infaq', '100', '2026-01-02', null, '5', 'linked'));
        $response = $this->router($repository)->dispatch('POST', '/contributions', $this->context([
            'category' => 'infaq', 'amount' => '100', 'date' => '2026-01-02', 'transaction_id' => '5',
        ]));
        self::assertSame(201, $response->status());
        self::assertSame('linked', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['record']['movement_origin']);
    }

    public function testNewExpenseReceivesTheExplicitAccountChoice(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::once())->method('create')
            ->with('42', self::callback(static fn (array $values): bool => $values['amount'] === '100'), '8', null)
            ->willReturn(new Contribution('7', '42', 'zakat', '100', '2026-01-02', '8', '5', 'created'));
        $response = $this->router($repository)->dispatch('POST', '/contributions', $this->context([
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-01-02', 'account_id' => '8',
        ]));
        self::assertSame(201, $response->status());
        self::assertSame('8', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['record']['account_id']);
    }

    public function testPageEscapesContentAndDisclosesUnavailableEstimate(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::once())->method('findAll')->with('42')->willReturn([
            new Contribution('7', '42', 'waqf', '100', '2026-01-02', null, '5', 'linked', null, '<script>recipient</script>'),
        ]);
        $response = $this->router($repository)->dispatch('GET', '/contributions', $this->context([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('&lt;script&gt;recipient&lt;/script&gt;', $response->body());
        self::assertStringNotContainsString('<script>recipient</script>', $response->body());
        self::assertStringContainsString('No estimate available', $response->body());
    }

    public function testContributionPageShowsTheSharedReconciliation(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->method('findAll')->willReturn([]);
        $zakat = $this->createMock(ZakatWorkflowService::class);
        $zakat->expects(self::once())->method('summary')->with('42', '2026-05', self::isType('string'))->willReturn([
            'estimate' => ['period' => '2026-05', 'result' => '250'],
            'reconciliation' => ['estimated' => '250', 'paid' => '100', 'remaining' => '150', 'payments' => []],
            'disclosure' => 'Estimate for review; not a religious ruling.',
        ]);
        $response = $this->router($repository, null, $zakat)->dispatch(
            'GET',
            '/contributions',
            $this->context([], ['period' => '2026-05'])
        );
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Rp 250', $response->body());
        self::assertStringContainsString('Rp 100', $response->body());
        self::assertStringContainsString('Rp 150', $response->body());
        self::assertStringContainsString('not a religious ruling', $response->body());
        self::assertStringContainsString('name="viewport"', $response->body());
    }

    public function testGoalProgressCorrectionAndDeletionUseAuthenticatedOwner(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $goals = $this->createMock(GoalRepository::class);
        $goals->expects(self::once())->method('correctEntry')->with('42', '7', '2026-03-01', '200')
            ->willReturn(['progress_change' => '100', 'effect' => 'The linked transaction was not changed.']);
        $goals->expects(self::once())->method('deleteEntry')->with('42', '7')
            ->willReturn(['progress_change' => '-200', 'effect' => 'The linked transaction was not changed.']);
        $router = $this->router($repository, $goals);
        $query = ['record_type' => 'goal_progress_entry'];
        $response = $router->dispatch('PUT', '/records/7', $this->context(['date' => '2026-03-01', 'amount' => '200'], $query));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('linked transaction was not changed', $response->body());
        self::assertSame(200, $router->dispatch('DELETE', '/records/7', $this->context([], $query))->status());
        self::assertSame(422, $router->dispatch('PUT', '/records/7', $this->context([
            'date' => '2026-03-01', 'amount' => '200', 'transaction_id' => '5',
        ], $query))->status());
        self::assertSame(422, $router->dispatch('DELETE', '/records/7', $this->context(['owner_id' => '43'], $query))->status());
        $context = $this->context([], $query);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('DELETE', '/records/7', $context)->status());
    }

    public function testForeignGoalProgressEntryIsNotDisclosed(): void
    {
        $goals = $this->createMock(GoalRepository::class);
        $goals->expects(self::once())->method('deleteEntry')->with('42', '99')
            ->willThrowException(new HttpException(404, 'The goal progress entry was not found.'));
        $response = $this->router($this->createMock(ContributionRepository::class), $goals)
            ->dispatch('DELETE', '/records/99', $this->context([], ['record_type' => 'goal_progress_entry']));
        self::assertSame(404, $response->status());
    }

    private function router(ContributionRepository $repository, ?GoalRepository $goals = null, ?ZakatWorkflowService $zakat = null): Router
    {
        $bills = $this->createMock(BillService::class);
        $bills->method('findPaymentAccounts')->willReturn([]);
        $router = new Router();
        (new ContributionController(
            new ContributionService($repository),
            new RecordCorrectionService($repository),
            $bills,
            new AuthMiddleware(),
            new GoalService($goals ?? $this->createMock(GoalRepository::class)),
            $zakat ?? $this->createMock(ZakatWorkflowService::class)
        ))->registerRoutes($router);
        return $router;
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     *  @return array<string, mixed>
     */
    private function context(array $body, array $query = []): array
    {
        $token = str_repeat('a', 64);
        return ['session' => ['user_id' => '42', 'csrf_token' => $token], 'csrf_request_token' => $token, 'body' => $body, 'query' => $query];
    }
}
