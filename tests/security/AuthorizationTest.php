<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class AuthorizationTest extends TestCase
{
    public function testOwnerCanReadAndWriteOwnSyntheticRecord(): void
    {
        $middleware = new AuthMiddleware();
        $record = ['owner_id' => 101, 'value' => 'original'];
        $session = ['user_id' => 101];

        $ownerId = $middleware->requireAuthenticatedUser($session);
        $middleware->authorizeOwner($ownerId, $record['owner_id']);
        $record['value'] = 'updated';
        $middleware->authorizeOwner($ownerId, $record['owner_id']);

        self::assertSame('updated', $record['value']);
    }

    public function testAnotherSyntheticUserCannotReadOrModifyRecord(): void
    {
        $middleware = new AuthMiddleware();
        $record = ['owner_id' => 101, 'value' => 'unchanged'];
        $before = $record;
        $otherUserId = $middleware->requireAuthenticatedUser(['user_id' => 202]);

        try {
            $middleware->authorizeOwner($otherUserId, $record['owner_id']);
            self::fail('Cross-owner read was allowed.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->statusCode());
        }

        try {
            $middleware->authorizeOwner($otherUserId, $record['owner_id']);
            $record['value'] = 'unauthorized update';
            self::fail('Cross-owner write was allowed.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->statusCode());
        }

        self::assertSame($before, $record);
    }

    public function testUnauthenticatedOrMalformedSessionsAreDenied(): void
    {
        $middleware = new AuthMiddleware();

        foreach ([[], ['user_id' => 0], ['user_id' => 'not-an-id']] as $session) {
            try {
                $middleware->requireAuthenticatedUser($session);
                self::fail('Invalid session was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->statusCode());
            }
        }
    }

    public function testInvalidOwnerIdentifiersAreRejected(): void
    {
        $this->expectException(HttpException::class);
        (new AuthMiddleware())->authorizeOwner(101, 'not-an-id');
    }
}
