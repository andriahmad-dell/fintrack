<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\ContributionValidationException;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\GoalValidationException;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Zakat\ZakatValidationException;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class ContributionController
{
    public function __construct(
        private readonly ContributionService $service,
        private readonly RecordCorrectionService $corrections,
        private readonly BillService $bills,
        private readonly AuthMiddleware $auth,
        private readonly GoalService $goals,
        private readonly ZakatWorkflowService $zakat
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/contributions', fn (array $p, array $c): Response => $this->show($c));
        $router->post('/contributions', fn (array $p, array $c): Response => $this->write($c, 'create'));
        $router->put('/records/{id}', fn (array $p, array $c): Response => $this->write($c, 'correct', $p['id']));
        $router->delete('/records/{id}', fn (array $p, array $c): Response => $this->write($c, 'delete', $p['id']));
    }

    /** @param array<string, mixed> $context */
    private function show(array $context): Response
    {
        $owner = $this->owner($context);
        $csrfToken = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);
        if (!is_string($csrfToken) || preg_match('/\A[a-f0-9]{64}\z/', $csrfToken) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $contributions = $this->service->findAll($owner);
        $accounts = $this->bills->findPaymentAccounts($owner);
        $query = $context['query'] ?? [];
        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }
        try {
            $period = ZakatWorkflowService::period($query['period'] ?? date('Y-m'));
            $summary = $this->zakat->summary($owner, $period, date('Y-m-d'));
        } catch (ZakatValidationException $exception) {
            return Response::json(['error' => ['field' => $exception->field, 'message' => $exception->getMessage()]], 422);
        }
        $pageTitle = 'Contributions';
        $currentPage = 'contributions';
        $root = dirname(__DIR__, 3);
        $contentRenderer = static function () use ($root, $contributions, $accounts, $csrfToken, $period, $summary): void {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'contributions.php';
        };
        ob_start();
        try {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
            $content = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
        return new Response(200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }

    /** @param array<string, mixed> $context */
    private function write(array $context, string $operation, ?string $id = null): Response
    {
        $owner = $this->owner($context);
        $recordType = null;
        if ($operation !== 'create') {
            $query = $context['query'] ?? [];
            $recordType = is_array($query) ? ($query['record_type'] ?? null) : null;
            if (!in_array($recordType, ['contribution', 'goal_progress_entry'], true)) {
                throw new HttpException(422, 'Select a supported record type.');
            }
        }
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            $payload = match ($operation) {
                'create' => ['record' => $this->service->create($owner, $body)->toArray()],
                'correct' => $recordType === 'goal_progress_entry'
                    ? $this->goals->correctEntry($owner, (string) $id, $body)
                    : $this->corrections->correct($owner, (string) $id, $body),
                'delete' => $recordType === 'goal_progress_entry'
                    ? $this->goals->deleteEntry($owner, (string) $id, $body)
                    : $this->delete($owner, (string) $id, $body),
                default => throw new \LogicException('Unknown contribution operation.'),
            };
        } catch (ContributionValidationException|GoalValidationException $exception) {
            return Response::json(['error' => ['field' => $exception->field, 'message' => $exception->getMessage()]], 422);
        }
        return Response::json($payload, $operation === 'create' ? 201 : 200);
    }

    /** @param array<string, mixed> $body
     *  @return array<string, mixed>
     */
    private function delete(string $owner, string $id, array $body): array
    {
        if ($body !== []) {
            throw new ContributionValidationException('request', 'The deletion request contains unsupported fields.');
        }
        return $this->corrections->delete($owner, $id);
    }

    /** @param array<string, mixed> $context */
    private function owner(array $context): string
    {
        $session = $context['session'] ?? null;
        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }
        return $this->auth->requireAuthenticatedUser($session);
    }
}
