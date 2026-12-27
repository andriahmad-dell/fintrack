<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use PHPUnit\Framework\TestCase;

final class ResponsiveLayoutRegressionTest extends TestCase
{
    public function testRepresentativeScreensKeepResponsiveAndKeyboardContracts(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');
        $js = file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/app.js');
        self::assertIsString($css);
        self::assertIsString($js);
        self::assertStringContainsString('@media (max-width: 48rem)', $css);
        self::assertStringContainsString('@media (min-width: 60rem)', $css);
        self::assertStringContainsString('min-height: 44px', $css);
        self::assertStringContainsString(':focus-visible', $css);
        self::assertStringContainsString("event.key === 'Escape'", $js);
        self::assertStringNotContainsString('overflow-x: hidden', $css);

        $screens = [
            'src/http/views/profile.php',
            'src/http/views/consumption.php',
            'src/http/views/rentals.php',
            'src/http/views/payslip-review.php',
            'src/http/views/reports.php',
            'src/http/views/salary.php',
        ];
        foreach ($screens as $screen) {
            self::assertFileExists(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $screen);
        }
    }
}
