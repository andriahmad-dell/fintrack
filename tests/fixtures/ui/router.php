<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 3);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$publicRoot = $projectRoot . DIRECTORY_SEPARATOR . 'public';

if (
    is_string($path)
    && str_starts_with($path, '/assets/')
    && is_file($publicRoot . str_replace('/', DIRECTORY_SEPARATOR, $path))
) {
    return false;
}

if ($path !== '/__ui-test') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';

    return true;
}

$pageTitle = 'Synthetic activity review';
$currentPage = 'activity';
$contentRenderer = static function (): void {
    require __DIR__ . '/synthetic-entry-review.php';
};

require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
