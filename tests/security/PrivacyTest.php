<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use PHPUnit\Framework\TestCase;

final class PrivacyTest extends TestCase
{
    public function testPrivatePhotoAndPayslipMarkersAreNotExposedInPublicPaths(): void
    {
        $root = dirname(__DIR__, 2);
        $marker = 'synthetic-private-fintrack-marker';
        $files = [
            $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php',
            $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'app.css',
            $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'app.js',
        ];
        foreach ($files as $file) {
            $content = file_get_contents($file);
            self::assertIsString($content);
            self::assertStringNotContainsString($marker, $content);
            self::assertStringNotContainsString('password_hash', $content);
            self::assertStringNotContainsString('storage_root=', $content);
        }
    }
}
