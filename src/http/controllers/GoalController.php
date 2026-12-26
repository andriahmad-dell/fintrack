<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\GoalValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class GoalController
{
    public function __construct(private readonly GoalService $service, private readonly AuthMiddleware $auth)
    {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/goals', fn (array $p, array $c): Response => $this->show($c));
        $router->post('/goals', fn (array $p, array $c): Response => $this->write($c, 'create'));
        $router->patch('/goals/{id}', fn (array $p, array $c): Response => $this->write($c, 'update', $p['id']));
        $router->post('/goals/{id}/progress-entries', fn (array $p, array $c): Response => $this->write($c, 'entry', $p['id']));
        $router->post('/goals/{id}/archive', fn (array $p, array $c): Response => $this->write($c, 'archive', $p['id']));
    }

    /** @param array<string, mixed> $context */
    private function show(array $context): Response
    {
        $owner = $this->owner($context);
        $csrfToken = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);
        if (!is_string($csrfToken) || preg_match('/\A[a-f0-9]{64}\z/', $csrfToken) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $goals = $this->service->findAll($owner);
        $pageTitle = 'Financial goals';
        $currentPage = 'goals';
        $root = dirname(__DIR__, 3);
        $contentRenderer = static function () use ($root, $goals, $csrfToken): void {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'goals.php';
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
    private function write(array $context, string $operation, ?string $goalId = null): Response
    {
        $owner = $this->owner($context);
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            $record = match ($operation) {
                'create' => $this->service->create($owner, $body),
                'update' => $this->service->update($owner, (string) $goalId, $body),
                'entry' => $this->service->addEntry($owner, (string) $goalId, $body),
                'archive' => $this->service->archive($owner, (string) $goalId, $body),
                default => throw new \LogicException('Unknown goal operation.'),
            };
        } catch (GoalValidationException $exception) {
            return Response::json(['error' => ['field' => $exception->field, 'message' => $exception->getMessage()]], 422);
        }
        return Response::json(['record' => $record->toArray()], in_array($operation, ['create', 'entry'], true) ? 201 : 200);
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
