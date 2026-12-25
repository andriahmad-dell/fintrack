<?php

declare(strict_types=1);

namespace FinTrack\Domain\Reports;

use InvalidArgumentException;

final class ReportValidationException extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
