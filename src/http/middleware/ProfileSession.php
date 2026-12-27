<?php

declare(strict_types=1);

namespace FinTrack\Http\Middleware;

use RuntimeException;

class ProfileSession
{
    public function signIn(string $owner, string $version): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
            throw new RuntimeException('The authenticated session could not be established.');
        }
        $_SESSION = ['user_id' => $owner, 'session_version' => $version];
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
