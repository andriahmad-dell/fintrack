<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Tests\Support\LayoutRenderer;
use PHPUnit\Framework\TestCase;

final class ResponsiveUiTest extends TestCase
{
    public function testSyntheticEntryAndReviewContentRendersInsideTheSharedShell(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString('Record an activity', $html);
        self::assertStringContainsString('Sample activity', $html);
        self::assertStringContainsString('Preview only. No information is saved.', $html);
        self::assertStringContainsString('aria-label="Primary navigation"', $html);
        self::assertStringContainsString('id="main-content"', $html);
    }

    public function testSyntheticReviewActionsDoNotClaimToPersistRecords(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString('data-preview-action', $html);
        self::assertStringContainsString('role="status" aria-live="polite"', $html);
        self::assertStringContainsString('No information is saved.', $html);
    }
}
