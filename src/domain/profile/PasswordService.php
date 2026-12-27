<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use FinTrack\Persistence\ProfileRepository;
use RuntimeException;

final class PasswordService
{
    public function __construct(private readonly ProfileRepository $repository)
    {
    }

    public function change(string $owner, mixed $current, mixed $password, mixed $confirmation): void
    {
        if (!is_string($current) || $current === '') {
            throw new ProfileValidationException('current_password', 'Enter your current password.');
        }

        self::validateNewPassword($password, $confirmation);
        $stored = $this->repository->passwordHash($owner);
        if ($stored === null || !password_verify($current, $stored)) {
            throw new ProfileValidationException('current_password', 'The current password is incorrect.');
        }

        if (!$this->repository->replacePassword($owner, $stored, self::hashPassword($password))) {
            throw new ProfileValidationException('current_password', 'The password changed. Sign in again and retry.');
        }
    }

    public static function hashNewPassword(mixed $password, mixed $confirmation): string
    {
        self::validateNewPassword($password, $confirmation);

        return self::hashPassword($password);
    }

    private static function validateNewPassword(mixed $password, mixed $confirmation): void
    {
        if (!is_string($password) || preg_match('//u', $password) !== 1 || preg_match_all('/./us', $password) < 12) {
            throw new ProfileValidationException('new_password', 'Use at least 12 characters.');
        }
        if (!is_string($confirmation) || !hash_equals($password, $confirmation)) {
            throw new ProfileValidationException('confirm_password', 'The password confirmation does not match.');
        }
    }

    private static function hashPassword(string $password): string
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('Secure password hashing is unavailable.');
        }
        $hash = password_hash($password, PASSWORD_ARGON2ID);
        if (!is_string($hash)) {
            throw new RuntimeException('The password could not be secured.');
        }

        return $hash;
    }
}
