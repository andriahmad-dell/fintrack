<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\UserProfile;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UserProfileTest extends TestCase
{
    public function testProfileDoesNotExposeThePasswordHashWhenEncoded(): void
    {
        $hash = PasswordService::hashNewPassword('synthetic passphrase', 'synthetic passphrase');
        $profile = new UserProfile('1', '42', 'Synthetic', null, 'none', $hash, '2026-01-01 00:00:00');
        self::assertStringNotContainsString($hash, json_encode($profile, JSON_THROW_ON_ERROR));
    }

    public function testActivePhotoRequiresAReference(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new UserProfile('1', '42', 'Synthetic', null, 'active', null, null);
    }
}
