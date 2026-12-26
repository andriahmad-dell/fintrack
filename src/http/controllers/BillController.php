<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\Bill;
use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\BillSeries;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\BillValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class BillController
{
    public function __construct(
        private readonly BillService $service,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/bills', fn (array $parameters, array $context): Response => $this->show($context));
        $router->post('/bills', fn (array $parameters, array $context): Response => $this->createOneTime($context));
        $router->put('/bills/{id}', fn (array $p, array $c): Response => $this->correctOccurrence($p['id'], $c));
        $router->post('/bills/{id}/cancel', fn (array $p, array $c): Response => $this->cancelOccurrence($p['id'], $c));
        $router->post('/bill-series', fn (array $parameters, array $context): Response => $this->createSeries($context));
        $router->post(
            '/bill-series/{id}/occurrences',
            fn (array $parameters, array $context): Response => $this->approveOccurrence($parameters['id'], $context)
        );
        $router->put(
            '/bill-series/{id}',
            fn (array $parameters, array $context): Response => $this->updateSeries($parameters['id'], $context)
        );
        $router->post(
            '/bill-series/{id}/status',
            fn (array $parameters, array $context): Response => $this->setSeriesStatus($parameters['id'], $context)
        );
        $router->post(
            '/bills/{id}/settlements',
            fn (array $parameters, array $context): Response => $this->settle($parameters['id'], $context)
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

            $month = $query['month'] ?? date('Y-m');

            if (!is_string($month)) {
                throw new BillValidationException('month', 'Select a valid bill month.');
            }

            return $this->render(
                $month,
                $this->service->findForMonth($ownerId, $month),
                $this->service->findSeries($ownerId),
                $this->service->findPaymentAccounts($ownerId),
                $this->csrfToken($context)
            );
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createOneTime(array $context): Response
    {
        try {
            $bill = $this->service->createOneTime($this->ownerId($context), $this->requestBody($context));

            return Response::json(['bill' => $bill->toArray()], 201, [
                'Location' => '/bills?month=' . rawurlencode(substr($bill->dueDate, 0, 7)),
            ]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function correctOccurrence(string $billId, array $context): Response
    {
        try {
            $bill = $this->service->correctOccurrence($this->ownerId($context), $billId, $this->requestBody($context));
            return Response::json(['bill' => $bill->toArray()]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function cancelOccurrence(string $billId, array $context): Response
    {
        try {
            $this->assertAllowedBodyKeys($this->requestBody($context), []);
            $bill = $this->service->cancelOccurrence($this->ownerId($context), $billId);
            return Response::json(['bill' => $bill->toArray()]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createSeries(array $context): Response
    {
        try {
            $series = $this->service->createSeries($this->ownerId($context), $this->requestBody($context));

            return Response::json(['series' => $series->toArray()], 201);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function approveOccurrence(string $seriesId, array $context): Response
    {
        try {
            $body = $this->requestBody($context);
            $this->assertAllowedBodyKeys($body, ['expected_due_date']);
            $expectedDueDate = $body['expected_due_date'] ?? null;

            if (!is_string($expectedDueDate)) {
                throw new BillValidationException('expected_due_date', 'Select the due date to approve.');
            }

            $bill = $this->service->approveNextOccurrence(
                $this->ownerId($context),
                $seriesId,
                $expectedDueDate
            );

            return Response::json(['bill' => $bill->toArray()], 201, [
                'Location' => '/bills?month=' . rawurlencode(substr($bill->dueDate, 0, 7)),
            ]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function updateSeries(string $seriesId, array $context): Response
    {
        try {
            $series = $this->service->updateSeries(
                $this->ownerId($context),
                $seriesId,
                $this->requestBody($context)
            );

            return Response::json(['series' => $series->toArray()]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function setSeriesStatus(string $seriesId, array $context): Response
    {
        try {
            $body = $this->requestBody($context);
            $this->assertAllowedBodyKeys($body, ['status']);
            $status = $body['status'] ?? null;

            if (!is_string($status)) {
                throw new BillValidationException('status', 'Select a series status.');
            }

            $series = $this->service->setSeriesStatus($this->ownerId($context), $seriesId, $status);

            return Response::json(['series' => $series->toArray()]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function settle(string $billId, array $context): Response
    {
        try {
            $bill = $this->service->settle(
                $this->ownerId($context),
                $billId,
                $this->requestBody($context)
            );

            return Response::json(['bill' => $bill->toArray()], 200, [
                'Location' => '/bills?month=' . rawurlencode(substr($bill->paidDate ?? $bill->dueDate, 0, 7)),
            ]);
        } catch (BillValidationException $exception) {
            return $this->validationResponse($exception);
        } catch (BillConflictException $exception) {
            return $this->conflictResponse($exception);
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
     * @param array<string, mixed> $body
     * @param list<string> $allowed
     */
    private function assertAllowedBodyKeys(array $body, array $allowed): void
    {
        foreach (array_keys($body) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new BillValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    private function validationResponse(BillValidationException $exception): Response
    {
        return Response::json([
            'error' => [
                'field' => $exception->field,
                'message' => $exception->getMessage(),
            ],
        ], 422);
    }

    private function conflictResponse(BillConflictException $exception): Response
    {
        return Response::json([
            'error' => [
                'field' => $exception->field,
                'message' => $exception->getMessage(),
            ],
        ], 409);
    }

    /**
     * @param list<Bill> $bills
     * @param list<BillSeries> $series
     * @param list<array{id: string, name: string, account_type: string, identifier_masked: ?string}> $paymentAccounts
     */
    private function render(
        string $month,
        array $bills,
        array $series,
        array $paymentAccounts,
        string $csrfToken
    ): Response {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Bills';
        $currentPage = 'bills';
        $contentRenderer = static function () use (
            $projectRoot,
            $month,
            $bills,
            $series,
            $paymentAccounts,
            $csrfToken
        ): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'bills.php';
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
