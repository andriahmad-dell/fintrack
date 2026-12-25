<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Reports\ReportValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class ReportController
{
    public function __construct(
        private readonly ReportService $service,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/dashboard', fn (array $parameters, array $context): Response => $this->show($context));
        $router->get('/reports', fn (array $parameters, array $context): Response => $this->show($context));
        $router->get(
            '/reports/{id}/records',
            fn (array $parameters, array $context): Response => $this->records($parameters['id'], $context)
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function show(array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $query = $this->query($context);
        $reportQuery = [];

        foreach (['period', 'income_basis', 'bill_basis'] as $field) {
            if (array_key_exists($field, $query)) {
                $reportQuery[$field] = $query[$field];
            }
        }

        try {
            $report = $this->service->buildReport($ownerId, $reportQuery);

            return $this->render($report, null, $query, [], 200);
        } catch (ReportValidationException $exception) {
            return $this->render(null, null, $query, [$exception->field => $exception->getMessage()], 422);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function records(string $reportId, array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $query = $this->query($context);
        $metric = $query['metric'] ?? null;

        if (!is_string($metric)) {
            return $this->render(
                null,
                null,
                [],
                ['metric' => 'Choose a report total to review its saved records.'],
                422
            );
        }

        try {
            $drilldown = $this->service->findRecords($ownerId, $reportId, $metric);

            return $this->render(null, $drilldown, [], [], 200);
        } catch (ReportValidationException $exception) {
            return $this->render(null, null, [], [$exception->field => $exception->getMessage()], 422);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function ownerId(array $context): string
    {
        $session = $context['session'] ?? null;

        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }

        return $this->authMiddleware->requireAuthenticatedUser($session);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function query(array $context): array
    {
        $query = $context['query'] ?? [];

        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }

        return $query;
    }

    /**
     * @param array<string, mixed>|null $report
     * @param array<string, mixed>|null $drilldown
     * @param array<string, mixed> $query
     * @param array<string, string> $errors
     */
    private function render(
        ?array $report,
        ?array $drilldown,
        array $query,
        array $errors,
        int $statusCode
    ): Response {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = $drilldown === null ? 'Dashboard and reports' : 'Report details';
        $currentPage = 'dashboard';
        $contentRenderer = static function () use ($projectRoot, $report, $drilldown, $query, $errors): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'reports.php';
        };
        ob_start();

        try {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
            $content = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        return new Response($statusCode, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }
}
