<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Zakat\ZakatValidationException;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class ZakatController
{
    public function __construct(
        private readonly ZakatWorkflowService $service,
        private readonly AuthMiddleware $auth
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/zakat', fn (array $p, array $c): Response => $this->show($c));
        $router->post('/zakat/settings', fn (array $p, array $c): Response => $this->write($c, false));
        $router->post('/zakat/estimates', fn (array $p, array $c): Response => $this->write($c, true));
        $router->post('/zakat/source-assignments', fn (array $p, array $c): Response => $this->assignSource($c));
    }

    /** @param array<string, mixed> $context */
    private function show(array $context): Response
    {
        $owner = $this->owner($context);
        $query = $context['query'] ?? [];
        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }
        try {
            $settings = $this->service->settings($owner);
            $period = ZakatWorkflowService::period($query['period'] ?? date('Y-m'));
            $basis = $query['basis'] ?? $settings['basis'];
            if (!is_string($basis)) {
                throw new ZakatValidationException('basis', 'Select earning period or receipt date.');
            }
            $sources = $this->service->sources($owner, $period, $basis);
            $sourceOptions = $this->service->sourceOptions($owner);
            $summary = $this->service->summary($owner, $period, date('Y-m-d'));
            $history = $this->service->history($owner, $period);
        } catch (ZakatValidationException $exception) {
            return $this->validationResponse($exception);
        }
        $csrfToken = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);
        if (!is_string($csrfToken) || preg_match('/\A[a-f0-9]{64}\z/', $csrfToken) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $pageTitle = 'Zakat estimate';
        $currentPage = 'zakat';
        $root = dirname(__DIR__, 3);
        $contentRenderer = static function () use ($root, $period, $basis, $settings, $sources, $sourceOptions, $summary, $history, $csrfToken): void {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'zakat.php';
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
    private function assignSource(array $context): Response
    {
        $owner = $this->owner($context);
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            $this->service->assignSource($owner, $body);
            return Response::json(['message' => 'Estimate source assigned.']);
        } catch (ZakatValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function write(array $context, bool $estimate): Response
    {
        $owner = $this->owner($context);
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            return $estimate
                ? Response::json($this->service->generate($owner, $body, date('Y-m-d')), 201)
                : Response::json(['settings' => $this->service->saveSettings($owner, $body)]);
        } catch (ZakatValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    private function validationResponse(ZakatValidationException $exception): Response
    {
        return Response::json(['error' => ['field' => $exception->field, 'message' => $exception->getMessage()]], 422);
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
