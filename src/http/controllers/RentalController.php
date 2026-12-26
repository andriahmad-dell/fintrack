<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use DateTimeImmutable;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Rentals\RentalService;
use FinTrack\Domain\Rentals\RentalValidation;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use Throwable;

final class RentalController
{
    public function __construct(
        private readonly RentalService $service,
        private readonly AuthMiddleware $auth,
        private readonly BillService $bills
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/rentals', fn (array $parameters, array $context): Response => $this->show($context));
        $router->get('/rentals/reports', fn (array $parameters, array $context): Response => $this->report($context));
        $router->post('/rentals/properties', fn (array $parameters, array $context): Response => $this->write($context, 'property'));
        $router->patch('/rentals/properties/{id}', fn (array $p, array $c): Response => $this->write($c, 'update_property', $p['id']));
        $router->post('/rentals/properties/{id}/archive', fn (array $p, array $c): Response => $this->write($c, 'archive_property', $p['id']));
        $router->post('/rentals/tenants', fn (array $parameters, array $context): Response => $this->write($context, 'tenant'));
        $router->delete('/rentals/tenants/{id}/alias', fn (array $p, array $c): Response => $this->write($c, 'clear_alias', null, $p['id']));
        $router->post('/rentals/{property_id}/leases', fn (array $p, array $c): Response => $this->write($c, 'lease', $p['property_id']));
        $router->post('/rentals/{property_id}/vacancies', fn (array $p, array $c): Response => $this->write($c, 'vacancy', $p['property_id']));
        $router->post('/rentals/{property_id}/charges', fn (array $p, array $c): Response => $this->write($c, 'charge', $p['property_id']));
        $router->put('/rentals/{property_id}/charges/{id}', fn (array $p, array $c): Response => $this->write($c, 'correct_charge', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/charges/{id}/cancel', fn (array $p, array $c): Response => $this->write($c, 'cancel_charge', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/charges/{id}/payments', fn (array $p, array $c): Response => $this->write($c, 'payment', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/deposits', fn (array $p, array $c): Response => $this->write($c, 'deposit', $p['property_id']));
        $router->put('/rentals/{property_id}/deposits/{id}', fn (array $p, array $c): Response => $this->write($c, 'correct_deposit', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/deposits/{id}/cancel', fn (array $p, array $c): Response => $this->write($c, 'cancel_deposit', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/deposits/{id}/movements', fn (array $p, array $c): Response => $this->write($c, 'deposit_movement', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/costs', fn (array $p, array $c): Response => $this->write($c, 'cost', $p['property_id']));
        $router->put('/rentals/{property_id}/costs/{id}', fn (array $p, array $c): Response => $this->write($c, 'correct_cost', $p['property_id'], $p['id']));
        $router->post('/rentals/{property_id}/costs/{id}/cancel', fn (array $p, array $c): Response => $this->write($c, 'cancel_cost', $p['property_id'], $p['id']));
    }

    /** @param array<string, mixed> $context */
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
        [$start, $end] = $this->period($query);
        $dashboard = $this->service->dashboard($ownerId, $start, $end);
        $report = $dashboard['report'];
        $data = $dashboard['data'];
        $accounts = $this->bills->findPaymentAccounts($ownerId);
        $csrfToken = $token;
        $pageTitle = 'Rentals';
        $currentPage = 'rentals';
        $root = dirname(__DIR__, 3);
        $contentRenderer = static function () use ($root, $report, $data, $accounts, $csrfToken, $start, $end): void {
            require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'rentals.php';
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
    private function write(array $context, string $operation, ?string $propertyId = null, ?string $recordId = null): Response
    {
        $ownerId = $this->ownerId($context);
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        try {
            $record = $this->service->write($ownerId, $operation, $propertyId, $recordId, $body);
        } catch (InvalidArgumentException $exception) {
            return Response::json(['error' => ['message' => $exception->getMessage()]], 422);
        }
        $payload = ['record' => $record];
        if (($body['unallocated'] ?? false) === true) {
            $payload['warning'] = 'Unallocated movements do not change an account balance.';
        }
        $isUpdate = in_array($operation, ['clear_alias', 'update_property', 'archive_property', 'correct_charge', 'cancel_charge', 'correct_deposit', 'cancel_deposit', 'correct_cost', 'cancel_cost'], true)
            || ($operation === 'lease' && !empty($body['lease_id']));
        return Response::json($payload, $isUpdate ? 200 : 201);
    }

    /** @param array<string, mixed> $context */
    private function ownerId(array $context): string
    {
        $session = $context['session'] ?? null;
        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }
        return $this->auth->requireAuthenticatedUser($session);
    }

    /** @param array<string, mixed> $context */
    private function report(array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $query = $context['query'] ?? [];
        if (!is_array($query)) {
            throw new HttpException(400, 'The request query is invalid.');
        }
        [$start, $end] = $this->period($query);
        $propertyId = $query['property_id'] ?? null;
        if ($propertyId !== null && !is_string($propertyId)) {
            throw new HttpException(422, 'Select a valid rental report period and property.');
        }
        try {
            if ($propertyId !== null) {
                RentalValidation::id($propertyId);
            }
        } catch (InvalidArgumentException) {
            throw new HttpException(422, 'Select a valid rental report period and property.');
        }

        return Response::json($this->service->report($ownerId, $start, $end, $propertyId));
    }

    /** @param array<string, mixed> $query
     * @return array{string, string}
     */
    private function period(array $query): array
    {
        $today = new DateTimeImmutable('today');
        $start = $query['start_date'] ?? $today->modify('first day of this month')->format('Y-m-d');
        $end = $query['end_date'] ?? $today->modify('last day of this month')->format('Y-m-d');
        if (!is_string($start) || !is_string($end)) {
            throw new HttpException(422, 'Select a valid rental report period.');
        }
        try {
            RentalValidation::date($start);
            RentalValidation::date($end);
            if ($end < $start) {
                throw new InvalidArgumentException('Invalid period.');
            }
        } catch (InvalidArgumentException) {
            throw new HttpException(422, 'Select a valid rental report period.');
        }
        return [$start, $end];
    }
}
