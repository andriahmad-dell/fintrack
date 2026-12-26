<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\MonthlyBudget;

$projectRoot = dirname(__DIR__, 3);
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$publicRoot = $projectRoot . DIRECTORY_SEPARATOR . 'public';

if ($path === '/budgets' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'error' => [
            'field' => 'line_items.0.planned_amount',
            'message' => 'Enter a whole-rupiah amount.',
        ],
    ], JSON_THROW_ON_ERROR);

    return true;
}

if (
    is_string($path)
    && str_starts_with($path, '/assets/')
    && is_file($publicRoot . str_replace('/', DIRECTORY_SEPARATOR, $path))
) {
    return false;
}

if ($path !== '/__budget-test') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';

    return true;
}

$mode = $_GET['mode'] ?? 'entry';
$yearMonth = '2026-05';
$csrfToken = str_repeat('b', 64);
$budget = null;

if ($mode === 'review') {
    $budget = new MonthlyBudget(
        '9001',
        '8001',
        $yearMonth,
        'active',
        [[
            'id' => '7001',
            'owner_id' => '8001',
            'budget_id' => '9001',
            'name' => 'Synthetic household costs',
            'category' => 'Household',
            'planned_amount' => '200000',
            'status' => 'active',
            'seed_source_key' => null,
            'seed_payload_hash' => null,
        ]],
        [
            [
                'id' => '6001',
                'owner_id' => '8001',
                'budget_line_item_id' => '7001',
                'transaction_type' => 'expense',
                'status' => 'posted',
                'amount' => '125000',
                'date' => '2026-05-12',
            ],
            [
                'id' => '6002',
                'owner_id' => '8001',
                'budget_line_item_id' => '7001',
                'transaction_type' => 'expense',
                'status' => 'void',
                'amount' => '50000',
                'date' => '2026-05-18',
            ],
        ]
    );
} elseif ($mode !== 'entry') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unknown synthetic screen.';

    return true;
}

$pageTitle = 'Monthly budget';
$currentPage = 'budgets';
$contentRenderer = static function () use ($projectRoot, $yearMonth, $budget, $csrfToken): void {
    require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
        . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'budgets.php';
};

require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
