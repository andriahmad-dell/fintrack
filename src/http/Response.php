<?php

declare(strict_types=1);

namespace FinTrack\Http;

use JsonException;

final readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private int $statusCode,
        private array $headers,
        private string $content
    ) {
    }

    /**
     * @throws JsonException
     */
    public static function json(array $payload, int $statusCode = 200, array $headers = []): self
    {
        return new self(
            $statusCode,
            array_merge([
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ], $headers),
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
        );
    }

    public function status(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->content;
    }
}
