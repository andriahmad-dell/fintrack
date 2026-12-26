<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class SalaryController
{
    public function __construct(
        private readonly SalaryService $service,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/salary', fn (array $parameters, array $context): Response => $this->show($context));
        $router->post('/income', fn (array $parameters, array $context): Response => $this->create($context));
        $router->put('/income/{id}', fn (array $p, array $c): Response => $this->correct($p['id'], $c));
        $router->post('/income/{id}/void', fn (array $p, array $c): Response => $this->void($p['id'], $c));
        $router->post(
            '/income/{id}/components',
            fn (array $parameters, array $context): Response => $this->addComponent($parameters['id'], $context)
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

            $earningPeriod = $query['earning_period'] ?? date('Y-m');

            if (!is_string($earningPeriod)) {
                throw new SalaryValidationException('earning_period', 'Select a valid earning period.');
            }

            return $this->render(
                $earningPeriod,
                $this->service->findForPeriod($ownerId, $earningPeriod),
                $this->csrfToken($context)
            );
        } catch (SalaryValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function create(array $context): Response
    {
        try {
            $income = $this->service->create($this->ownerId($context), $this->requestBody($context));

            return Response::json(['income' => $income->toArray()], 201, [
                'Location' => '/salary?earning_period=' . rawurlencode($income->earningPeriod),
            ]);
        } catch (SalaryValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function correct(string $incomeId, array $context): Response
    {
        try {
            $income = $this->service->correct($this->ownerId($context), $incomeId, $this->requestBody($context));
            return Response::json(['income' => $income->toArray()]);
        } catch (SalaryValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function void(string $incomeId, array $context): Response
    {
        if ($this->requestBody($context) !== []) {
            throw new HttpException(422, 'The void request must not contain fields.');
        }
        try {
            $income = $this->service->void($this->ownerId($context), $incomeId);
            return Response::json(['income' => $income->toArray()]);
        } catch (SalaryValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function addComponent(string $incomeId, array $context): Response
    {
        try {
            $income = $this->service->addComponent(
                $this->ownerId($context),
                $incomeId,
                $this->requestBody($context)
            );

            return Response::json(['income' => $income->toArray()], 201, [
                'Location' => '/salary?earning_period=' . rawurlencode($income->earningPeriod),
            ]);
        } catch (SalaryValidationException $exception) {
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

    private function validationResponse(SalaryValidationException $exception): Response
    {
        return Response::json([
            'error' => [
                'field' => $exception->field,
                'message' => $exception->getMessage(),
            ],
        ], 422);
    }

    /**
     * @param list<IncomeRecord> $incomeRecords
     */
    private function render(string $earningPeriod, array $incomeRecords, string $csrfToken): Response
    {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Salary';
        $currentPage = 'income';
        $contentRenderer = static function () use (
            $projectRoot,
            $earningPeriod,
            $incomeRecords,
            $csrfToken
        ): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'salary.php';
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
