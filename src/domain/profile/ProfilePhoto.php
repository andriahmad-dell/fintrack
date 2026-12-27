<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use InvalidArgumentException;

final readonly class ProfilePhoto
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $storageKey,
        public string $mimeType,
        public int $sizeBytes,
        public string $checksum,
        public string $status
    ) {
        foreach ([$id, $ownerId] as $value) {
            if (preg_match('/\A[1-9][0-9]{0,19}\z/', $value) !== 1
                || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
                throw new InvalidArgumentException('A profile photo identifier is invalid.');
            }
        }
        if (preg_match('/\A[a-f0-9]{64}\z/', $storageKey) !== 1
            || preg_match('/\A[a-f0-9]{64}\z/', $checksum) !== 1
            || !in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
            || $sizeBytes < 1 || $sizeBytes > 5242880
            || !in_array($status, ['active', 'removed'], true)) {
            throw new InvalidArgumentException('The profile photo metadata is invalid.');
        }
    }
}
