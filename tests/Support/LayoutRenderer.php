<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use Throwable;

final class LayoutRenderer
{
    public static function render(
        string $pageTitle = 'Activity & review',
        string $currentPage = 'activity'
    ): string {
        $contentRenderer = static function (): void {
            require dirname(__DIR__) . '/fixtures/ui/synthetic-entry-review.php';
        };

        ob_start();

        try {
            require dirname(__DIR__, 2) . '/src/http/views/layout.php';

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
    }
}
