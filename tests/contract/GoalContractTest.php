<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\Goal;
use FinTrack\Domain\Finance\GoalProgressEntry;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Http\Controllers\GoalController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class GoalContractTest extends TestCase
{
    public function testOwnerScopedWritesAndProgressLink(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('create')->with('42', 'Emergency', '1000', '2027-01-01')
            ->willReturn(new Goal('7', '42', 'Emergency', '1000', '2027-01-01', 'active'));
        $repository->expects(self::once())->method('addEntry')->with('42', '7', '2026-01-01', '200', '5')
            ->willReturn(new GoalProgressEntry('1', '42', '7', '2026-01-01', '200', '5'));
        $repository->expects(self::once())->method('update')->with('42', '7', 'Updated', '1200', '2027-01-01')
            ->willReturn(new Goal('7', '42', 'Updated', '1200', '2027-01-01', 'active'));
        $repository->expects(self::once())->method('archive')->with('42', '7')
            ->willReturn(new Goal('7', '42', 'Updated', '1200', '2027-01-01', 'archived'));
        $router = $this->router($repository);
        self::assertSame(201, $router->dispatch('POST', '/goals', $this->context([
            'name' => ' Emergency ', 'target_amount' => '1000', 'target_date' => '2027-01-01',
        ]))->status());
        $response = $router->dispatch('POST', '/goals/7/progress-entries', $this->context([
            'date' => '2026-01-01', 'amount' => '200', 'transaction_id' => '5',
        ]));
        self::assertSame(201, $response->status());
        self::assertSame('5', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['record']['transaction_id']);
        self::assertSame(200, $router->dispatch('PATCH', '/goals/7', $this->context([
            'name' => 'Updated', 'target_amount' => '1200', 'target_date' => '2027-01-01',
        ]))->status());
        self::assertSame(200, $router->dispatch('POST', '/goals/7/archive', $this->context([]))->status());
    }

    public function testRejectsInjectionInvalidInputAndMissingCsrf(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::never())->method('create');
        $router = $this->router($repository);
        $body = ['name' => 'Goal', 'target_amount' => '10', 'target_date' => '2027-01-01', 'owner_id' => '43'];
        self::assertSame(422, $router->dispatch('POST', '/goals', $this->context($body))->status());
        unset($body['owner_id']);
        $body['target_amount'] = '0';
        self::assertSame(422, $router->dispatch('POST', '/goals', $this->context($body))->status());
        $context = $this->context($body);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/goals', $context)->status());
        self::assertSame(401, $router->dispatch('GET', '/goals', [])->status());
        $context = $this->context($body);
        unset($context['session']['user_id']);
        self::assertSame(401, $router->dispatch('POST', '/goals', $context)->status());
    }

    public function testForeignGoalAndTransactionAreNotDisclosed(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('addEntry')->with('42', '7', '2026-01-01', '20', '99')
            ->willThrowException(new HttpException(404, 'The transaction was not found.'));
        $response = $this->router($repository)->dispatch('POST', '/goals/7/progress-entries', $this->context([
            'date' => '2026-01-01', 'amount' => '20', 'transaction_id' => '99',
        ]));
        self::assertSame(404, $response->status());
    }

    public function testForeignGoalArchiveIsNotDisclosed(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('archive')->with('42', '99')
            ->willThrowException(new HttpException(404, 'The goal was not found.'));
        self::assertSame(404, $this->router($repository)->dispatch('POST', '/goals/99/archive', $this->context([]))->status());
    }

    public function testArchivedGoalRejectsNewProgressAndEdits(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->method('update')->willThrowException(new HttpException(409, 'Archived goals cannot be edited or receive new progress.'));
        $repository->method('addEntry')->willThrowException(new HttpException(409, 'Archived goals cannot be edited or receive new progress.'));
        $router = $this->router($repository);
        self::assertSame(409, $router->dispatch('PATCH', '/goals/7', $this->context([
            'name' => 'Goal', 'target_amount' => '100', 'target_date' => '2027-01-01',
        ]))->status());
        self::assertSame(409, $router->dispatch('POST', '/goals/7/progress-entries', $this->context([
            'date' => '2026-01-01', 'amount' => '10',
        ]))->status());
    }

    public function testPageSeparatesArchivedGoalsAndEscapesUserContent(): void
    {
        $repository = $this->createMock(GoalRepository::class);
        $repository->expects(self::once())->method('findAllByOwner')->with('42')->willReturn([
            new Goal('7', '42', '<script>Goal</script>', '1000', '2027-01-01', 'active', [
                new GoalProgressEntry('1', '42', '7', '2026-01-01', '200', '5'),
            ]),
            new Goal('8', '42', 'Old goal', '500', '2027-01-01', 'archived'),
        ]);
        $response = $this->router($repository)->dispatch('GET', '/goals', $this->context([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('&lt;script&gt;Goal&lt;/script&gt;', $response->body());
        self::assertStringNotContainsString('<script>Goal</script>', $response->body());
        self::assertStringContainsString('Archived goals', $response->body());
        self::assertStringContainsString('Old goal', $response->body());
        self::assertStringNotContainsString('action="/goals/8/progress-entries"', $response->body());
        self::assertStringNotContainsString('action="/goals/8" method="post"', $response->body());
        self::assertStringContainsString('data-goal-form', $response->body());
        self::assertStringContainsString('/records/1?record_type=goal_progress_entry', $response->body());
        self::assertStringContainsString('Correct progress entry', $response->body());
        self::assertStringContainsString('Delete progress entry', $response->body());
    }

    private function router(GoalRepository $repository): Router
    {
        $router = new Router();
        (new GoalController(new GoalService($repository), new AuthMiddleware()))->registerRoutes($router);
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
