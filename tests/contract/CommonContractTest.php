<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CommonContractTest extends TestCase
{
    public function testUnauthenticatedRoutesReturnSafeUnauthorizedResponse(): void
    {
        $router = new Router();
        $router->get('/private', static function (): Response {
            (new AuthMiddleware())->requireAuthenticatedUser([]);

            return Response::json(['ok' => true]);
        });

        $response = $router->dispatch('GET', '/private');

        self::assertSame(401, $response->status());
        self::assertSame(
            ['error' => ['message' => 'Authentication is required.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testNotFoundAndMethodNotAllowedResponsesAreSafe(): void
    {
        $router = new Router();
        $router->get('/records/{id}', static fn (array $params): Response => Response::json($params));

        self::assertSame(404, $router->dispatch('GET', '/missing')->status());
        $methodResponse = $router->dispatch('POST', '/records/1');

        self::assertSame(405, $methodResponse->status());
        self::assertSame('GET, HEAD', $methodResponse->headers()['Allow']);
    }

    public function testStateChangingRoutesRejectMissingCsrfAndAcceptMatchingTokens(): void
    {
        $router = new Router();
        $writes = 0;
        $router->post('/records', static function () use (&$writes): Response {
            ++$writes;

            return Response::json(['saved' => true]);
        });
        $token = str_repeat('c', 64);

        self::assertSame(419, $router->dispatch('POST', '/records')->status());
        self::assertSame(0, $writes);

        $response = $router->dispatch('POST', '/records', [
            'session' => ['csrf_token' => $token],
            'csrf_request_token' => $token,
        ]);

        self::assertSame(200, $response->status());
        self::assertSame(1, $writes);
    }

    public function testInternalErrorsAreLoggedWithoutExposingDetails(): void
    {
        $logged = [];
        $handler = new ErrorHandler(static function (string $message, array $context) use (&$logged): void {
            $logged[] = [$message, $context];
        });
        $response = $handler->toResponse(new RuntimeException('private synthetic detail'));

        self::assertSame(500, $response->status());
        self::assertStringNotContainsString('private synthetic detail', $response->body());
        self::assertSame('An unexpected error occurred.', json_decode($response->body(), true)['error']['message']);
        self::assertCount(1, $logged);
        self::assertStringNotContainsString('private synthetic detail', json_encode($logged));
    }

    public function testExpectedErrorsRetainOnlyTheirSafePublicMessage(): void
    {
        $response = (new ErrorHandler())->toResponse(new HttpException(422, 'The amount is invalid.'));

        self::assertSame(422, $response->status());
        self::assertSame(
            ['error' => ['message' => 'The amount is invalid.']],
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)
        );
    }
}
