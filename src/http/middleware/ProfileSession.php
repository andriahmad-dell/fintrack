<?php

declare(strict_types=1);

namespace FinTrack\Http\Middleware;

use RuntimeException;

class ProfileSession
{
    public function signIn(string $owner, string $version): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('The authenticated session could not be established.');
        }
        $csrfToken = $_SESSION['csrf_token'] ?? null;
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('The authenticated session could not be established.');
        }
        $_SESSION = [
            'user_id' => $owner,
            'session_version' => $version,
        ];
        if (is_string($csrfToken) && preg_match('/\A[a-f0-9]{64}\z/', $csrfToken) === 1) {
            $_SESSION['csrf_token'] = $csrfToken;
        }
    }

    public function invalidate(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('The authenticated session is unavailable.');
        }
        $_SESSION = [];
        if (!session_destroy()) {
            throw new RuntimeException('The authenticated session could not be closed.');
        }
    }
}
