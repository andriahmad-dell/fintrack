<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Payslips;

use PHPUnit\Framework\TestCase;

final class PayslipConfigTest extends TestCase
{
    public function testProductionUploadsRequireHostingCapabilityVerification(): void
    {
        $names = [
            'APP_ENV',
            'FINTRACK_PAYSLIP_UPLOADS_ENABLED',
            'FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED',
            'FINTRACK_PRIVATE_STORAGE_PATH',
            'FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED',
        ];
        $originalValues = [];

        foreach ($names as $name) {
            $value = getenv($name);
            $originalValues[$name] = $value === false ? null : $value;
        }

        try {
            putenv('APP_ENV=production');
            putenv('FINTRACK_PAYSLIP_UPLOADS_ENABLED=1');
            putenv('FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED=0');
            putenv('FINTRACK_PRIVATE_STORAGE_PATH=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'synthetic-private');
            putenv('FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED=1');
            $disabled = require dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
            self::assertFalse($disabled['uploads_enabled']);

            putenv('FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED=1');
            $enabled = require dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
            self::assertTrue($enabled['uploads_enabled']);
        } finally {
            foreach ($originalValues as $name => $value) {
                if ($value === null) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }

    public function testWindowsUploadsRequireExplicitPrivateStorageAclVerification(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('The Windows ACL upload gate applies only on Windows.');
        }

        $names = [
            'APP_ENV',
            'FINTRACK_PAYSLIP_UPLOADS_ENABLED',
            'FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED',
            'FINTRACK_PRIVATE_STORAGE_PATH',
            'FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED',
        ];
        $originalValues = [];

        foreach ($names as $name) {
            $value = getenv($name);
            $originalValues[$name] = $value === false ? null : $value;
        }

        try {
            putenv('APP_ENV=development');
            putenv('FINTRACK_PAYSLIP_UPLOADS_ENABLED=1');
            putenv('FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED=0');
            putenv('FINTRACK_PRIVATE_STORAGE_PATH=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'synthetic-private');
            putenv('FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED=0');
            $disabled = require dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
            self::assertFalse($disabled['uploads_enabled']);

            putenv('FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED=1');
            $enabled = require dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
            self::assertTrue($enabled['uploads_enabled']);
        } finally {
            foreach ($originalValues as $name => $value) {
                if ($value === null) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }
}
