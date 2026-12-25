<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use RuntimeException;

final class AccountConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message = 'A balance snapshot already exists for this account and date.'
    ) {
        parent::__construct($message);
    }
}
