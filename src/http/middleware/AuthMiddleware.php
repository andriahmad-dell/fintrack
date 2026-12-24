<?php

declare(strict_types=1);

namespace FinTrack\Http\Middleware;

use FinTrack\Support\HttpException;
use RuntimeException;

final class AuthMiddleware
{
    public function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            throw new RuntimeException('Cannot start a session after response output.');
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        session_set_cookie_params([
            'httponly' => true,
            'secure' => $https,
            'samesite' => 'Lax',
            'path' => '/',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start the authenticated session.');
        }
    }

    /**
     * @param array<string, mixed>|null $session
     */
    public function requireAuthenticatedUser(?array $session = null): string
    {
        $session ??= session_status() === PHP_SESSION_ACTIVE ? ($_SESSION ?? []) : [];
        $userId = $session['user_id'] ?? null;

        if (!is_int($userId) && !is_string($userId)) {
            throw new HttpException(401, 'Authentication is required.');
        }

        $normalizedId = $this->normalizeId($userId);

        if ($normalizedId === null) {
            throw new HttpException(401, 'Authentication is required.');
        }

        return $normalizedId;
    }

    public function authorizeOwner(int|string $authenticatedUserId, int|string $recordOwnerId): void
    {
        $userId = $this->normalizeId($authenticatedUserId);
        $ownerId = $this->normalizeId($recordOwnerId);

        if ($userId === null) {
            throw new HttpException(401, 'Authentication is required.');
        }

        if ($ownerId === null || !hash_equals($userId, $ownerId)) {
            throw new HttpException(403, 'You are not authorized to access this record.');
        }
    }

    private function normalizeId(int|string $id): ?string
    {
        $value = (string) $id;

        if (preg_match('/\A[0-9]+\z/', $value) !== 1) {
            return null;
        }

        $normalized = ltrim($value, '0');

        return $normalized === '' ? null : $normalized;
    }
}
