<?php

declare(strict_types=1);

namespace FinTrack\Support;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(private readonly int $httpStatus, string $safeMessage)
    {
        if ($httpStatus < 400 || $httpStatus > 599) {
            throw new RuntimeException('HTTP exception status must be an error status.');
        }

        parent::__construct($safeMessage);
    }

    public function statusCode(): int
    {
        return $this->httpStatus;
    }

    public function safeMessage(): string
    {
        return $this->getMessage();
    }
}
