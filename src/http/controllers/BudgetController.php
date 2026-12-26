<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\BudgetConflictException;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Domain\Finance\BudgetValidationException;
use FinTrack\Domain\Finance\MonthlyBudget;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class BudgetController
{
    public function __construct(
        private readonly BudgetService $service,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/budgets', fn (array $parameters, array $context): Response => $this->show($context));
        $router->post('/budgets', fn (array $parameters, array $context): Response => $this->create($context));
        $router->put(
            '/budgets/{id}',
            fn (array $parameters, array $context): Response => $this->update($parameters['id'], $context)
        );
        $router->post(
            '/budgets/{id}/archive',
            fn (array $parameters, array $context): Response => $this->archive($parameters['id'], $context)
        );
        $router->post(
            '/budgets/{id}/lines/{lineId}/retire',
            fn (array $parameters, array $context): Response => $this->retireLine($parameters['id'], $parameters['lineId'], $context)
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function show(array $context): Response
    {
        try {
            $ownerId = $this->ownerId($context);
            $query = $context['query'] ?? [];

            if (!is_array($query)) {
                throw new HttpException(400, 'The request query is invalid.');
            }

            $yearMonth = $query['year_month'] ?? date('Y-m');

            if (!is_string($yearMonth)) {
                throw new BudgetValidationException('year_month', 'Select a valid budget month.');
            }

            $budget = $this->service->findForMonth($ownerId, $yearMonth);
            $csrfToken = $this->csrfToken($context);

            return $this->render($yearMonth, $budget, $csrfToken);
        } catch (BudgetValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function create(array $context): Response
    {
        try {
            $budget = $this->service->create(
                $this->ownerId($context),
                $this->requestBody($context)
            );

            return Response::json(['budget' => $budget->toArray()], 201, [
                'Location' => '/budgets?year_month=' . rawurlencode($budget->yearMonth),
            ]);
        } catch (BudgetValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BudgetConflictException $exception) {
            return Response::json([
                'error' => [
                    'field' => $exception->field,
                    'message' => $exception->getMessage(),
                ],
            ], 409);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function update(string $budgetId, array $context): Response
    {
        try {
            $budget = $this->service->update(
                $this->ownerId($context),
                $budgetId,
                $this->requestBody($context)
            );

            return Response::json(['budget' => $budget->toArray()]);
        } catch (BudgetValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    private function archive(string $budgetId, array $context): Response
    {
        try {
            return Response::json(['budget' => $this->service->archive($this->ownerId($context), $budgetId)->toArray()]);
        } catch (BudgetValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    private function retireLine(string $budgetId, string $lineId, array $context): Response
    {
        try {
            return Response::json(['budget' => $this->service->retireLine($this->ownerId($context), $budgetId, $lineId)->toArray()]);
        } catch (BudgetValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function requestBody(array $context): array
    {
        $body = $context['body'] ?? [];

        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }

        unset($body['_csrf'], $body['csrf_token']);

        return $body;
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
     */
    private function csrfToken(array $context): string
    {
        $token = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);

        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }

        return $token;
    }

    private function validationResponse(BudgetValidationException $exception): Response
    {
        return Response::json([
            'error' => [
                'field' => $exception->field,
                'message' => $exception->getMessage(),
            ],
        ], 422);
    }

    private function render(string $yearMonth, ?MonthlyBudget $budget, string $csrfToken): Response
    {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Monthly budget';
        $currentPage = 'budgets';
        $contentRenderer = static function () use ($projectRoot, $yearMonth, $budget, $csrfToken): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'budgets.php';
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

        return new Response(200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }
}
