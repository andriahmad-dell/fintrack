<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use FinTrack\Persistence\ProfileRepository;
use FinTrack\Support\HttpException;

final class AuthenticationService
{
    public function __construct(private readonly ProfileRepository $repository)
    {
    }

    /** @return array{id: string, session_version: string} */
    public function authenticate(mixed $email, mixed $password): array
    {
        if (!is_string($email) || !is_string($password) || $email === '' || $password === '') {
            throw new HttpException(401, 'The email or password is incorrect.');
        }
        $details = $this->repository->loginDetails($email);
        if ($details === null || !password_verify($password, $details['password_hash'])) {
            throw new HttpException(401, 'The email or password is incorrect.');
        }

        return ['id' => $details['id'], 'session_version' => $details['session_version']];
    }

    /** @param array<string, mixed> $session */
    public function requireCurrentSession(array $session): void
    {
        $owner = $session['user_id'] ?? null;
        $version = $session['session_version'] ?? null;
        if ((!is_string($owner) && !is_int($owner)) || !is_string($version)
            || preg_match('/\A[1-9][0-9]*\z/', $version) !== 1
            || !$this->repository->sessionIsCurrent((string) $owner, $version)) {
            throw new HttpException(401, 'Authentication is required.');
        }
    }
}
