<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileValidationException;
use FinTrack\Domain\Profile\InitialPasswordService;
use FinTrack\Persistence\ProfileRepository;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PasswordChangeTest extends TestCase
{
    public function testWrongCurrentPasswordDoesNotChangeTheHash(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('passwordHash')->with('42')->willReturn(PasswordService::hashNewPassword('old password 123', 'old password 123'));
        $repository->expects(self::never())->method('replacePassword');

        $this->expectException(ProfileValidationException::class);
        (new PasswordService($repository))->change('42', 'wrong password', 'new password 123', 'new password 123');
    }

    public function testShortAndMismatchedPasswordsAreRejectedWithoutWriting(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::never())->method('replacePassword');
        $service = new PasswordService($repository);
        foreach ([['short', 'short'], ['valid password', 'different password']] as [$password, $confirmation]) {
            try {
                $service->change('42', 'old password', $password, $confirmation);
                self::fail('Invalid new password was accepted.');
            } catch (ProfileValidationException $exception) {
                self::assertContains($exception->field, ['new_password', 'confirm_password']);
            }
        }
    }

    public function testPasswordAcceptsTwelveUnrestrictedUnicodeCharactersWithoutTruncation(): void
    {
        $password = str_repeat('é', 12) . str_repeat('a', 80);
        $hash = PasswordService::hashNewPassword($password, $password);
        self::assertTrue(password_verify($password, $hash));
        self::assertFalse(password_verify(substr($password, 0, 72) . 'different', $hash));
        $simple = str_repeat('a', 12);
        self::assertTrue(password_verify($simple, PasswordService::hashNewPassword($simple, $simple)));
    }

    public function testSuccessfulChangeUsesThePreviouslyVerifiedHash(): void
    {
        $old = PasswordService::hashNewPassword('old password 123', 'old password 123');
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('passwordHash')->with('42')->willReturn($old);
        $repository->expects(self::once())->method('replacePassword')->with(
            '42',
            $old,
            self::callback(static fn (string $hash): bool => password_verify('new password 123', $hash))
        )->willReturn(true);
        (new PasswordService($repository))->change('42', 'old password 123', 'new password 123', 'new password 123');
    }

    public function testConcurrentPasswordChangeIsNotOverwritten(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('passwordHash')->willReturn(PasswordService::hashNewPassword('old password 123', 'old password 123'));
        $repository->method('replacePassword')->willReturn(false);
        $this->expectException(ProfileValidationException::class);
        (new PasswordService($repository))->change('42', 'old password 123', 'new password 123', 'new password 123');
    }

    public function testInitialProvisioningRefusesToOverwriteAnExistingPassword(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::once())->method('provisionPassword')->with(
            '42',
            self::callback(static fn (string $hash): bool => password_verify('synthetic passphrase', $hash))
        )->willReturn(false);
        $this->expectException(RuntimeException::class);
        (new InitialPasswordService($repository))->provision('42', 'synthetic passphrase', 'synthetic passphrase');
    }
}
