<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileImageValidator;
use FinTrack\Domain\Profile\ProfileValidationException;
use PHPUnit\Framework\TestCase;

final class ProfileSecurityRegressionTest extends TestCase
{
    public function testPasswordPolicyPreservesExistingHashOnRejectedChange(): void
    {
        $existing = PasswordService::hashNewPassword('synthetic-old-pass', 'synthetic-old-pass');
        try {
            PasswordService::hashNewPassword('short', 'short');
            self::fail('Short password was accepted.');
        } catch (ProfileValidationException) {
            self::assertStringStartsWith('$argon2', $existing);
        }
        self::assertTrue(password_verify('synthetic-old-pass', $existing));
    }

    public function testUnsafePhotoContentIsRejectedBeforeReplacement(): void
    {
        try {
            (new ProfileImageValidator())->validate('synthetic-not-an-image');
            self::fail('Unsafe photo content was accepted.');
        } catch (ProfileValidationException $exception) {
            self::assertSame('photo', $exception->field);
        }
    }
}
