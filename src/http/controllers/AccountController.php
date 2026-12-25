<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Finance\AccountConflictException;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\AccountValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class AccountController
{
    public function __construct(
        private readonly AccountService $service,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get(
            '/accounts',
            fn (array $parameters, array $context): Response => $this->show($context)
        );
        $router->post(
            '/accounts',
            fn (array $parameters, array $context): Response => $this->createAccount($context)
        );
        $router->patch(
            '/accounts/{id}',
            fn (array $parameters, array $context): Response => $this->updateAccount($parameters['id'], $context)
        );
        $router->post(
            '/accounts/{id}/snapshots',
            fn (array $parameters, array $context): Response => $this->createSnapshot($parameters['id'], $context)
        );
        $router->post(
            '/transactions',
            fn (array $parameters, array $context): Response => $this->createTransaction($context)
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function show(array $context): Response
    {
        $ownerId = $this->ownerId($context);
        $overview = $this->service->buildOverview($ownerId);

        return $this->render($overview, $this->csrfToken($context));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createAccount(array $context): Response
    {
        try {
            $account = $this->service->createAccount($this->ownerId($context), $this->requestBody($context));

            return Response::json(['account' => $account->toArray()], 201, [
                'Location' => '/accounts',
            ]);
        } catch (AccountValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        } catch (AccountConflictException $exception) {
            return Response::json([
                'error' => ['field' => $exception->field, 'message' => $exception->getMessage()],
            ], 409);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function updateAccount(string $accountId, array $context): Response
    {
        try {
            $account = $this->service->updateAccount(
                $this->ownerId($context),
                $accountId,
                $this->requestBody($context)
            );

            // Omit Location header on 200 JSON responses so PHP's SAPI does not emit 302.
            return Response::json(['account' => $account->toArray()], 200);
        } catch (AccountValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createSnapshot(string $accountId, array $context): Response
    {
        try {
            $snapshot = $this->service->createSnapshot(
                $this->ownerId($context),
                $accountId,
                $this->requestBody($context)
            );

            return Response::json(['snapshot' => $snapshot->toArray()], 201, [
                'Location' => '/accounts',
            ]);
        } catch (AccountValidationException $exception) {
            return $this->validationResponse($exception->field, $exception->getMessage());
        } catch (AccountConflictException $exception) {
            return Response::json([
                'error' => ['field' => $exception->field, 'message' => $exception->getMessage()],
            ], 409);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createTransaction(array $context): Response
    {
        try {
            $transaction = $this->service->createTransaction(
                $this->ownerId($context),
                $this->requestBody($context)
            );

            return Response::json(['transaction' => $transaction->toArray()], 201, [
                'Location' => '/accounts',
            ]);
        } catch (AccountValidationException $exception) {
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

    private function validationResponse(string $field, string $message): Response
    {
        return Response::json(['error' => ['field' => $field, 'message' => $message]], 422);
    }

    /**
     * @param array<string, mixed> $overview
     */
    private function render(array $overview, string $csrfToken): Response
    {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Accounts and snapshots';
        $currentPage = 'accounts';
        $contentRenderer = static function () use ($projectRoot, $overview, $csrfToken): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'accounts.php';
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
