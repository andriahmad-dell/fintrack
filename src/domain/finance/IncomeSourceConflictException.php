<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use RuntimeException;

final class IncomeSourceConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message = 'An income source with this name already exists.'
    ) {
        parent::__construct($message);
    }
}
