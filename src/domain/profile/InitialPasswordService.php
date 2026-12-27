<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use FinTrack\Persistence\ProfileRepository;
use RuntimeException;

final class InitialPasswordService
{
    public function __construct(private readonly ProfileRepository $repository)
    {
    }

    public function provision(string $owner, mixed $password, mixed $confirmation): void
    {
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $owner) !== 1
            || (strlen($owner) === 20 && strcmp($owner, '18446744073709551615') > 0)) {
            throw new ProfileValidationException('user', 'Provide a valid existing user ID.');
        }
        $hash = PasswordService::hashNewPassword($password, $confirmation);
        if (!$this->repository->provisionPassword($owner, $hash)) {
            throw new RuntimeException('The user is unavailable or already has a password.');
        }
    }
}
