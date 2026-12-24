<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Tests\Support\LayoutRenderer;
use PHPUnit\Framework\TestCase;

final class ResponsiveLayoutTest extends TestCase
{
    public function testSharedLayoutAndStylesDeclarePhoneAndDesktopBehavior(): void
    {
        $html = LayoutRenderer::render();
        $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');

        self::assertIsString($css);
        self::assertStringContainsString(
            '<meta name="viewport" content="width=device-width, initial-scale=1">',
            $html
        );
        self::assertStringContainsString('@media (max-width: 48rem)', $css);
        self::assertStringContainsString('@media (min-width: 60rem)', $css);
        self::assertStringContainsString('min-height: 44px', $css);
        self::assertStringContainsString('min-width: 0', $css);
        self::assertStringNotContainsString('overflow-x: hidden', $css);
    }

    public function testSharedLayoutLinksTheResponsiveStylesheet(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString(
            '<link rel="stylesheet" href="/assets/css/app.css">',
            $html
        );
    }
}
