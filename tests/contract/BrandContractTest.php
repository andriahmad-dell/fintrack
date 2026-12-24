<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Tests\Support\LayoutRenderer;
use PHPUnit\Framework\TestCase;

final class BrandContractTest extends TestCase
{
    public function testTemporaryTextWordmarkUsesConsistentFinTrackName(): void
    {
        $html = LayoutRenderer::render();

        self::assertStringContainsString('<span class="wordmark">FinTrack</span>', $html);
        self::assertStringContainsString('<title>Activity &amp; review | FinTrack</title>', $html);
        self::assertStringContainsString('aria-label="FinTrack home"', $html);
    }
}
