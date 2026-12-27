<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Tests\Support\ProfileMySqlTarget;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProfileTargetGuardTest extends TestCase
{
    public function testGrantsMustBeLiteralSchemaScopedDmlOnly(): void
    {
        $grant = "GRANT SELECT, INSERT, UPDATE, DELETE ON `fintrack\\_t018\\_profile\\_test`.* TO `fintrack_t018_test`@`localhost`";
        ProfileMySqlTarget::assertGrants(["GRANT USAGE ON *.* TO `fintrack_t018_test`@`localhost`", $grant]);
        self::assertTrue(true);
        foreach ([
            str_replace('\\_', '_', $grant),
            str_replace('DELETE ON', 'DELETE, CREATE ON', $grant),
            $grant . ' WITH GRANT OPTION',
        ] as $invalid) {
            try {
                ProfileMySqlTarget::assertGrants([$invalid]);
                self::fail('An unsafe grant was accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testWrongTargetOrMissingApprovalStopsBeforeConnecting(): void
    {
        $required = [
            'FINTRACK_PROFILE_MYSQL_INTEGRATION' => '1',
            'FINTRACK_PROFILE_T018_APPROVED' => '1',
            'FINTRACK_PROFILE_T018_HOST' => '127.0.0.1',
            'FINTRACK_PROFILE_T018_PORT' => '3306',
            'FINTRACK_PROFILE_T018_DATABASE' => 'fintrack_t018_profile_test',
            'FINTRACK_PROFILE_T018_USERNAME' => 'fintrack_t018_test',
            'FINTRACK_PROFILE_T018_STORAGE' => ProfileMySqlTarget::STORAGE,
            'FINTRACK_PROFILE_T018_ACL_VERIFIED' => '1',
        ];
        $previous = [];
        foreach (array_keys($required + ['FINTRACK_PROFILE_T018_PASSWORD' => '']) as $name) {
            $previous[$name] = getenv($name);
        }
        try {
            putenv('FINTRACK_PROFILE_T018_PASSWORD');
            foreach (array_keys($required) as $changed) {
                foreach ($required as $name => $value) {
                    putenv($name . '=' . ($name === $changed ? 'invalid' : $value));
                }
                try {
                    ProfileMySqlTarget::connect();
                    self::fail('An invalid guard value was accepted.');
                } catch (RuntimeException $exception) {
                    self::assertSame('The isolated T018 target is not explicitly configured and approved.', $exception->getMessage());
                }
            }
        } finally {
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }
}
