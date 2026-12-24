<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Domain\Finance\Money;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class SecurityMiddlewareTest extends TestCase
{
    public function testItValidatesRequiredStringsAndWholeIdrAmounts(): void
    {
        $middleware = new SecurityMiddleware();

        self::assertSame('Budget', $middleware->requireString('name', ' Budget ', 20));
        self::assertSame('1000', (string) $middleware->requireIdrAmount('amount', '1000'));

        foreach (['', 10, '   '] as $invalid) {
            try {
                $middleware->requireString('name', $invalid, 20);
                self::fail('Invalid string input was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(422, $exception->statusCode());
            }
        }

        try {
            $middleware->requireIdrAmount('amount', '1.50');
            self::fail('Fractional IDR input was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
    }

    public function testItEnforcesMaximumStringLength(): void
    {
        $this->expectException(HttpException::class);
        (new SecurityMiddleware())->requireString('name', 'too long', 3);
    }

    public function testSafeMethodsDoNotRequireCsrfTokens(): void
    {
        $middleware = new SecurityMiddleware();

        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $middleware->assertCsrfToken($method, null, null);
        }

        self::assertTrue(true);
    }

    public function testStateChangingMethodsRequireMatchingCsrfTokens(): void
    {
        $middleware = new SecurityMiddleware();
        $token = str_repeat('a', 64);

        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $middleware->assertCsrfToken($method, $token, $token);
        }

        foreach ([[null, $token], [$token, null], [$token, str_repeat('b', 64)]] as [$sessionToken, $requestToken]) {
            try {
                $middleware->assertCsrfToken('POST', $sessionToken, $requestToken);
                self::fail('Invalid CSRF token was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(419, $exception->statusCode());
            }
        }
    }

    public function testItCreatesCsrfTokensWithoutReplacingExistingTokens(): void
    {
        $middleware = new SecurityMiddleware();
        $session = [];
        $token = $middleware->csrfToken($session);

        self::assertSame(64, strlen($token));
        self::assertSame($token, $middleware->csrfToken($session));
    }

    public function testInvalidHttpMethodsAreRejected(): void
    {
        $this->expectException(HttpException::class);
        (new SecurityMiddleware())->assertCsrfToken('INVALID', null, null);
    }
}
