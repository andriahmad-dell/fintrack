<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\IncomeSource;
use FinTrack\Domain\Finance\IncomeSourceConflictException;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\IncomeSourceValidationException;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Domain\Finance\OtherIncomeValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class OtherIncomeController
{
    public function __construct(
        private readonly OtherIncomeService $incomeService,
        private readonly IncomeSourceService $sourceService,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get(
            '/other-income',
            fn (array $parameters, array $context): Response => $this->show($context)
        );
        $router->post(
            '/other-income',
            fn (array $parameters, array $context): Response => $this->createIncome($context)
        );
        $router->put('/other-income/{id}', fn (array $p, array $c): Response => $this->correctIncome($p['id'], $c));
        $router->post('/other-income/{id}/void', fn (array $p, array $c): Response => $this->voidIncome($p['id'], $c));
        $router->post(
            '/income-sources',
            fn (array $parameters, array $context): Response => $this->createSource($context)
        );
        $router->patch(
            '/income-sources/{id}',
            fn (array $parameters, array $context): Response => $this->setSourceStatus($parameters['id'], $context)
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

            $period = $query['period'] ?? date('Y-m');
            $basis = $query['basis'] ?? 'earning_period';

            if (!is_string($period)) {
                throw new OtherIncomeValidationException('period', 'Select a valid reporting period.');
            }

            if (!is_string($basis)) {
                throw new OtherIncomeValidationException('basis', 'Select a valid reporting basis.');
            }

            return $this->render(
                $period,
                $basis,
                $this->incomeService->findForPeriod($ownerId, $period, $basis),
                $this->sourceService->findAll($ownerId),
                $this->csrfToken($context)
            );
        } catch (OtherIncomeValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createIncome(array $context): Response
    {
        try {
            $income = $this->incomeService->create($this->ownerId($context), $this->requestBody($context));

            return Response::json(['income' => $income->toArray()], 201, [
                'Location' => $this->returnLocation($context),
            ]);
        } catch (OtherIncomeValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function correctIncome(string $incomeId, array $context): Response
    {
        try {
            return Response::json(['income' => $this->incomeService->correct(
                $this->ownerId($context),
                $incomeId,
                $this->requestBody($context)
            )->toArray()]);
        } catch (OtherIncomeValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        }
    }

    /** @param array<string, mixed> $context */
    private function voidIncome(string $incomeId, array $context): Response
    {
        $ownerId = $this->ownerId($context);
        if ($this->requestBody($context) !== []) {
            throw new HttpException(422, 'The void request must not contain fields.');
        }
        try {
            return Response::json(['income' => $this->incomeService->void($ownerId, $incomeId)->toArray()]);
        } catch (OtherIncomeValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        }
    }

    /** @param array<string, mixed> $context */
    private function createSource(array $context): Response
    {
        try {
            $source = $this->sourceService->create($this->ownerId($context), $this->requestBody($context));

            return Response::json(['source' => $source->toArray()], 201, [
                'Location' => $this->returnLocation($context),
            ]);
        } catch (IncomeSourceValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        } catch (IncomeSourceConflictException $exception) {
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
    private function setSourceStatus(string $sourceId, array $context): Response
    {
        try {
            $body = $this->requestBody($context);
            $status = $body['status'] ?? null;

            if (!is_string($status)) {
                throw new IncomeSourceValidationException('status', 'Select active or inactive.');
            }

            $source = $this->sourceService->setStatus($this->ownerId($context), $sourceId, $status);

            return Response::json(['source' => $source->toArray()], 200);
        } catch (IncomeSourceValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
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

    /**
     * @param array<string, mixed> $context
     */
    private function returnLocation(array $context): string
    {
        $query = $context['query'] ?? [];
        $period = is_array($query) && is_string($query['period'] ?? null)
            ? $query['period']
            : date('Y-m');
        $basis = is_array($query) && in_array($query['basis'] ?? null, ['earning_period', 'received_date'], true)
            ? $query['basis']
            : 'earning_period';

        return '/other-income?period=' . rawurlencode($period) . '&basis=' . rawurlencode($basis);
    }

    private function validationResponse(string $field, string $message): Response
    {
        return Response::json(['error' => ['field' => $field, 'message' => $message]], 422);
    }

    /**
     * @param list<IncomeRecord> $incomeRecords
     * @param list<IncomeSource> $incomeSources
     */
    private function render(
        string $period,
        string $basis,
        array $incomeRecords,
        array $incomeSources,
        string $csrfToken
    ): Response {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Other income';
        $currentPage = 'income';
        $contentRenderer = static function () use (
            $projectRoot,
            $period,
            $basis,
            $incomeRecords,
            $incomeSources,
            $csrfToken
        ): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'other-income.php';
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
