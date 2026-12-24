<?php

declare(strict_types=1);

namespace FinTrack\Http\Middleware;

use FinTrack\Domain\Finance\Money;
use FinTrack\Support\HttpException;
use InvalidArgumentException;

final class SecurityMiddleware
{
    public function requireString(string $field, mixed $value, int $maximumLength): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new HttpException(422, sprintf('%s must be valid text.', $field));
        }

        $normalized = trim($value);
        $length = preg_match_all('/./us', $normalized);

        if ($normalized === '' || $length === false || $length > $maximumLength) {
            throw new HttpException(422, sprintf('%s is required and must not exceed %d characters.', $field, $maximumLength));
        }

        return $normalized;
    }

    public function requireIdrAmount(string $field, mixed $value): Money
    {
        if (!is_string($value) && !is_int($value)) {
            throw new HttpException(422, sprintf('%s must be a whole-rupiah amount.', $field));
        }

        try {
            return Money::fromIdr($value);
        } catch (InvalidArgumentException) {
            throw new HttpException(422, sprintf('%s must be a whole-rupiah amount.', $field));
        }
    }

    /**
     * @param array<string, mixed> $session
     */
    public function csrfToken(array &$session): string
    {
        $token = $session['csrf_token'] ?? null;

        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $session['csrf_token'] = $token;
        }

        return $token;
    }

    public function assertCsrfToken(string $method, ?string $sessionToken, ?string $requestToken): void
    {
        $method = strtoupper($method);

        if (preg_match('/\A[A-Z]+\z/', $method) !== 1) {
            throw new HttpException(405, 'The request method is not allowed.');
        }

        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new HttpException(405, 'The request method is not allowed.');
        }

        $validSessionToken = is_string($sessionToken) && preg_match('/\A[a-f0-9]{64}\z/', $sessionToken) === 1;
        $validRequestToken = is_string($requestToken) && preg_match('/\A[a-f0-9]{64}\z/', $requestToken) === 1;

        if (!$validSessionToken || !$validRequestToken || !hash_equals($sessionToken, $requestToken)) {
            throw new HttpException(419, 'The request could not be verified. Refresh and try again.');
        }
    }
}
