<?php

declare(strict_types=1);

namespace FinTrack\Support;

use Closure;
use FinTrack\Http\Response;
use Throwable;

final class ErrorHandler
{
    private readonly ?Closure $logger;

    public function __construct(?callable $logger = null)
    {
        $this->logger = $logger === null ? null : Closure::fromCallable($logger);
    }

    public function register(): void
    {
        set_exception_handler(function (Throwable $exception): void {
            $response = $this->toResponse($exception);
            http_response_code($response->status());

            foreach ($response->headers() as $name => $value) {
                header($name . ': ' . $value);
            }

            echo $response->body();
        });
    }

    public function toResponse(Throwable $exception): Response
    {
        if ($exception instanceof HttpException) {
            return Response::json(
                ['error' => ['message' => $exception->safeMessage()]],
                $exception->statusCode()
            );
        }

        $context = ['exception_class' => get_class($exception)];

        if ($this->logger !== null) {
            ($this->logger)('Unhandled application exception.', $context);
        } else {
            error_log('Unhandled application exception: ' . $context['exception_class']);
        }

        return Response::json(
            ['error' => ['message' => 'An unexpected error occurred.']],
            500
        );
    }
}
