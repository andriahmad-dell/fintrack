<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use RuntimeException;
use Throwable;

final class IncomeSourceValidationException extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
