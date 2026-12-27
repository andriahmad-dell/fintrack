<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Consumption\ConsumptionService;
use FinTrack\Domain\Reports\ConsumptionReportService;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use Throwable;

final class ConsumptionController
{
    public function __construct(
        private readonly ConsumptionService $service,
        private readonly ConsumptionReportService $reports,
        private readonly AuthMiddleware $auth
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/consumption', fn (array $p, array $c): Response => $this->show($c));
        $router->get('/consumption/reports', fn (array $p, array $c): Response => $this->report($c));
        $router->post('/consumption', fn (array $p, array $c): Response => $this->write($c));
        $router->patch('/consumption/{id}', fn (array $p, array $c): Response => $this->write($c, $p['id']));
    }

    /** @param array<string,mixed> $context */
    private function show(array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $token = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);
        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $query = $context['query'] ?? [];
        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }
        [$start, $end, $category] = $this->period($query);
        $report = $this->reports->report($ownerId, $start, $end, $category);
        $records = $this->service->findForPeriod($ownerId, $start, $end, $category);
        $pageTitle = 'Consumption';
        $currentPage = 'consumption';
        $csrfToken = $token;
        $root = dirname(__DIR__, 3);
        $contentRenderer = static function () use ($root, $report, $records, $csrfToken, $start, $end, $category): void {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'consumption.php';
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
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }

    /** @param array<string,mixed> $context */
    private function report(array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $query = $context['query'] ?? [];
        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }
        [$start, $end, $category] = $this->period($query);
        return Response::json($this->reports->report($ownerId, $start, $end, $category), 200);
    }

    /** @param array<string,mixed> $context */
    private function write(array $context, ?string $recordId = null): Response
    {
        $ownerId = $this->ownerId($context);
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            $record = $recordId === null
                ? $this->service->create($ownerId, $body)
                : $this->service->update($ownerId, $recordId, $body);
        } catch (InvalidArgumentException $exception) {
            return Response::json(['error' => ['message' => $exception->getMessage()]], 422);
        }
        $payload = [
            'id' => $record->id,
            'category' => $record->category,
            'date' => $record->date,
            'period' => $record->period,
            'amount' => $record->amount,
            'quantity' => $record->quantity,
            'unit' => $record->unit,
            'transaction_id' => $record->transactionId,
            'bill_id' => $record->billId,
        ];
        return Response::json(['record' => $payload], $recordId === null ? 201 : 200);
    }

    /** @param array<string,mixed> $context */
    private function ownerId(array $context): string
    {
        $session = $context['session'] ?? null;
        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }
        return $this->auth->requireAuthenticatedUser($session);
    }

    /** @param array<string,mixed> $query
     * @return array{string,string,?string}
     */
    private function period(array $query): array
    {
        $today = new \DateTimeImmutable('today');
        $start = $query['start_date'] ?? $today->modify('first day of this month')->format('Y-m-d');
        $end = $query['end_date'] ?? $today->modify('last day of this month')->format('Y-m-d');
        $category = $query['category'] ?? null;
        if (!is_string($start) || !is_string($end) || ($category !== null && !is_string($category))) {
            throw new HttpException(422, 'Select a valid consumption period.');
        }
        try {
            if (!\FinTrack\Domain\Consumption\ConsumptionValidation::validDate($start)
                || !\FinTrack\Domain\Consumption\ConsumptionValidation::validDate($end)
                || $end < $start) {
                throw new InvalidArgumentException('Invalid period.');
            }
            if ($category !== null) {
                if (!\FinTrack\Domain\Consumption\ConsumptionValidation::validCategory($category)) {
                    throw new InvalidArgumentException('Invalid category.');
                }
            }
        } catch (InvalidArgumentException) {
            throw new HttpException(422, 'Select a valid consumption period and category.');
        }
        return [$start, $end, $category];
    }
}
