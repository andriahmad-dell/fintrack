<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final class BudgetValidationException extends InvalidArgumentException
{
    public function __construct(
        public readonly string $field,
        string $message
    ) {
        parent::__construct($message);
    }
}
