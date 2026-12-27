<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Persistence\ProfileRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class AuthenticationTest extends TestCase
{
    public function testCorrectCredentialsReturnOnlyIdentityAndSessionVersion(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('loginDetails')->with('synthetic@example.test')->willReturn([
            'id' => '42', 'password_hash' => PasswordService::hashNewPassword('synthetic passphrase', 'synthetic passphrase'),
            'session_version' => '7',
        ]);
        self::assertSame(
            ['id' => '42', 'session_version' => '7'],
            (new AuthenticationService($repository))->authenticate('synthetic@example.test', 'synthetic passphrase')
        );
    }

    public function testWrongOrUnprovisionedCredentialsAreDenied(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('loginDetails')->willReturn(null);
        $this->expectException(HttpException::class);
        (new AuthenticationService($repository))->authenticate('synthetic@example.test', 'synthetic passphrase');
    }

    public function testStaleAndUnversionedSessionsAreDenied(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('sessionIsCurrent')->willReturn(false);
        $service = new AuthenticationService($repository);
        foreach ([['user_id' => '42'], ['user_id' => '42', 'session_version' => '1']] as $session) {
            try {
                $service->requireCurrentSession($session);
                self::fail('A stale or unversioned session was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->statusCode());
            }
        }
    }
}
