<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use InvalidArgumentException;

final readonly class UserProfile
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $displayName,
        public ?string $photoReference,
        public string $photoStatus,
        private ?string $passwordHash,
        public ?string $passwordUpdatedAt
    ) {
        foreach ([$id, $ownerId] as $value) {
            if (preg_match('/\A[1-9][0-9]{0,19}\z/', $value) !== 1
                || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
                throw new InvalidArgumentException('A profile identifier is invalid.');
            }
        }
        if (preg_match('//u', $displayName) !== 1 || preg_match_all('/./us', $displayName) > 120
            || !in_array($photoStatus, ['none', 'active'], true)
            || ($photoStatus === 'none') !== ($photoReference === null)
            || ($photoReference !== null && (preg_match('/\A[1-9][0-9]{0,19}\z/', $photoReference) !== 1
                || (strlen($photoReference) === 20 && strcmp($photoReference, '18446744073709551615') > 0)))
            || ($passwordHash !== null && (password_get_info($passwordHash)['algo'] ?? null) === null)) {
            throw new InvalidArgumentException('The user profile is invalid.');
        }
    }
}
