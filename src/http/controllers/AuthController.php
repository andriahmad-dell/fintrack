<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;

final class AuthController
{
    public function __construct(
        private readonly AuthenticationService $authentication,
        private readonly ProfileSession $session
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/login', fn (array $parameters, array $context): Response => $this->form($context));
        $router->post('/login', fn (array $parameters, array $context): Response => $this->login($context));
    }

    /** @param array<string, mixed> $context */
    private function login(array $context): Response
    {
        $body = $context['body'] ?? null;
        if (!is_array($body) || array_diff(array_keys($body), ['email', 'password', '_csrf']) !== []) {
            throw new HttpException(422, 'The request contains unsupported fields.');
        }
        try {
            $identity = $this->authentication->authenticate($body['email'] ?? null, $body['password'] ?? null);
        } catch (HttpException $exception) {
            if ($exception->statusCode() !== 401) {
                throw $exception;
            }

            return $this->form($context, true);
        }
        $this->session->signIn($identity['id'], $identity['session_version']);

        return new Response(303, ['Location' => '/profile', 'Cache-Control' => 'no-store'], '');
    }

    /** @param array<string, mixed> $context */
    private function form(array $context, bool $invalid = false): Response
    {
        $session = $context['session'] ?? null;
        $token = is_array($session) ? ($session['csrf_token'] ?? null) : null;
        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $csrfToken = htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'login.php';

        return new Response($invalid ? 401 : 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ], (string) ob_get_clean());
    }
}
