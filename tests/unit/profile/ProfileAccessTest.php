<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Middleware\ProfileAccess;
use FinTrack\Persistence\ProfileRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class ProfileAccessTest extends TestCase
{
    public function testProtectedRoutesRejectOldOrUnversionedSessions(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('sessionIsCurrent')->willReturn(false);
        $access = new ProfileAccess(new AuthMiddleware(), new AuthenticationService($repository));
        $access->authorize('/login', []);
        foreach ([['user_id' => '42'], ['user_id' => '42', 'session_version' => '1']] as $session) {
            try {
                $access->authorize('/profile/photo', $session);
                self::fail('A stale session was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->statusCode());
            }
        }
    }

    public function testCurrentSessionCanReachProtectedRoutes(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::once())->method('sessionIsCurrent')->with('42', '2')->willReturn(true);
        (new ProfileAccess(new AuthMiddleware(), new AuthenticationService($repository)))
            ->authorize('/profile', ['user_id' => '42', 'session_version' => '2']);
    }
}
