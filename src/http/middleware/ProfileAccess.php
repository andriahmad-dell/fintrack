<?php

declare(strict_types=1);

namespace FinTrack\Http\Middleware;

use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Support\HttpException;

final class ProfileAccess
{
    public function __construct(
        private readonly AuthMiddleware $auth,
        private readonly AuthenticationService $authentication
    ) {
    }

    /** @param array<string, mixed> $session */
    public function authorize(string $target, array $session): void
    {
        $path = parse_url($target, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            throw new HttpException(400, 'The request path is invalid.');
        }
        if ($path === '/login') {
            return;
        }
        $this->auth->requireAuthenticatedUser($session);
        $this->authentication->requireCurrentSession($session);
    }
}
