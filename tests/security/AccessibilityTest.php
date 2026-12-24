<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Tests\Support\LayoutRenderer;
use PHPUnit\Framework\TestCase;

final class AccessibilityTest extends TestCase
{
    public function testLayoutProvidesSkipNavigationAndLabeledPrimaryNavigation(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString(
            '<a class="skip-link" href="#main-content">Skip to main content</a>',
            $html
        );
        self::assertStringContainsString(
            '<nav id="primary-navigation" class="primary-nav" aria-label="Primary navigation">',
            $html
        );
        self::assertStringContainsString('aria-current="page"', $html);
        self::assertLessThan(
            strpos($html, '<main'),
            strpos($html, 'Skip to main content')
        );
    }

    public function testFocusableMarkupFollowsTheIntendedDocumentOrder(): void
    {
        $html = LayoutRenderer::render();
        $markers = [
            'class="skip-link"',
            'class="brand"',
            'data-nav-toggle',
            'id="primary-navigation"',
            'id="description"',
            'id="amount"',
            'data-preview-action',
        ];
        $positions = array_map(
            static fn (string $marker): int|false => strpos($html, $marker),
            $markers
        );

        self::assertNotContains(false, $positions);
        $sortedPositions = $positions;
        sort($sortedPositions);

        self::assertSame($positions, $sortedPositions);
    }

    public function testFieldErrorsAreNamedAssociatedAndNotColorOnly(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString('<label for="amount">Amount (IDR)</label>', $html);
        self::assertStringContainsString('aria-describedby="amount-help amount-error"', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringContainsString(
            '<span class="error-prefix">Error:</span> Enter a whole-rupiah amount.',
            $html
        );
    }

    public function testLayoutHasKeyboardToggleAndVisibleFocusStyles(): void
    {
        $html = LayoutRenderer::render();
        $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');
        $javascript = file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/app.js');

        self::assertIsString($css);
        self::assertIsString($javascript);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('aria-controls="primary-navigation"', $html);
        self::assertStringContainsString(':focus-visible', $css);
        self::assertStringContainsString('outline-offset:', $css);
        self::assertStringContainsString("event.key === 'Escape'", $javascript);
    }

    public function testTitleIsEscapedInTheRenderedLayout(): void
    {
        $html = LayoutRenderer::render('<script>alert(1)</script>');

        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt; | FinTrack',
            $html
        );
        self::assertStringNotContainsString('<title><script>', $html);
    }
}
