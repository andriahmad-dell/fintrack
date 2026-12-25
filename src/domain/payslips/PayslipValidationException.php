<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use RuntimeException;

final class PayslipValidationException extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
