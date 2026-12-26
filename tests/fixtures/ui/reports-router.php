<?php

declare(strict_types=1);

use FinTrack\Domain\Reports\ReportPeriod;
use FinTrack\Domain\Reports\ReportValidationException;

$projectRoot = dirname(__DIR__, 3);
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$publicRoot = $projectRoot . DIRECTORY_SEPARATOR . 'public';

if (
    is_string($path)
    && str_starts_with($path, '/assets/')
    && is_file($publicRoot . str_replace('/', DIRECTORY_SEPARATOR, $path))
) {
    return false;
}

$pageTitle = str_starts_with((string) $path, '/reports/') ? 'Report details' : 'Dashboard and reports';
$currentPage = 'dashboard';
$query = $_GET;
$errors = [];
$report = null;
$drilldown = null;

if ($path === '/reports') {
    try {
        $periodInput = is_string($_GET['period'] ?? null) ? $_GET['period'] : '2026-05';
        $incomeBasis = is_string($_GET['income_basis'] ?? null) ? $_GET['income_basis'] : 'earning_period';
        $billBasis = is_string($_GET['bill_basis'] ?? null) ? $_GET['bill_basis'] : 'due_date';
        $selection = ReportPeriod::parse($periodInput, $incomeBasis, $billBasis);
        $period = new ReportPeriod(
            '77',
            '42',
            $selection['period_type'],
            $selection['start_date'],
            $selection['end_date'],
            $selection['date_basis'],
            $selection['income_basis'],
            $selection['bill_basis']
        );
        $previous = ReportPeriod::comparisonSelection($selection);
        $report = [
            'period' => $period->toArray(),
            'metrics' => [
                'income' => ['amount' => '900000', 'count' => 1, 'basis' => $incomeBasis],
                'actual_spending' => ['amount' => '330000', 'count' => 2, 'basis' => 'transaction_date'],
                'budget' => [
                    'planned_amount' => '500000',
                    'actual_amount' => '330000',
                    'variance' => '170000',
                    'planned_count' => 1,
                    'actual_count' => 2,
                    'basis' => 'budget_month',
                ],
                'net_cash_flow' => ['amount' => '570000', 'count' => 3, 'basis' => 'transaction_date'],
                'bills' => [
                    'amount' => $billBasis === 'payment_date' ? '150000' : null,
                    'amount_available' => $billBasis === 'payment_date',
                    'count' => $billBasis === 'payment_date' ? 1 : 2,
                    'basis' => $billBasis,
                ],
                'category_spending' => [
                    [
                        'category' => 'Household',
                        'amount' => '330000',
                        'count' => 2,
                        'basis' => 'transaction_date',
                    ],
                    'contributions' => ['amount' => '0', 'count' => 0, 'basis' => 'contribution_date', 'categories' => []],
                ],
                'snapshots' => [
                    'basis' => 'snapshot_date',
                    'count' => 1,
                    'records' => [[
                        'id' => '88',
                        'date' => '2026-05-31',
                        'description' => 'Synthetic household account',
                        'amount' => '1200000',
                        'review_status' => 'confirmed',
                    ]],
                ],
            ],
            'comparison' => $previous === null ? null : [
                'period' => $previous,
                'metrics' => [
                    'income' => ['amount' => '800000'],
                    'actual_spending' => ['amount' => '280000'],
                    'net_cash_flow' => ['amount' => '520000'],
                ],
            ],
        ];
    } catch (ReportValidationException $exception) {
        $errors = [$exception->field => $exception->getMessage()];
        http_response_code(422);
    }
} elseif (preg_match('/\A\/reports\/77\/records\z/', (string) $path) === 1) {
    $metric = is_string($_GET['metric'] ?? null) ? $_GET['metric'] : 'income';
    $periodInput = is_string($_GET['period'] ?? null) ? $_GET['period'] : '2026-05';
    $incomeBasis = is_string($_GET['income_basis'] ?? null) ? $_GET['income_basis'] : 'earning_period';
    $billBasis = is_string($_GET['bill_basis'] ?? null) ? $_GET['bill_basis'] : 'due_date';
    $selection = ReportPeriod::parse($periodInput, $incomeBasis, $billBasis);
    $basis = match ($metric) {
        'income' => $incomeBasis,
        'contributions' => 'contribution_date',
        'budget_planned', 'budget_actual' => 'budget_month',
        'bills' => $billBasis,
        'snapshots' => 'snapshot_date',
        default => 'transaction_date',
    };
    $drilldown = [
        'period' => (new ReportPeriod(
            '77',
            '42',
            $selection['period_type'],
            $selection['start_date'],
            $selection['end_date'],
            $selection['date_basis'],
            $selection['income_basis'],
            $selection['bill_basis']
        ))
            ->toArray(),
        'metric' => $metric,
        'basis' => $basis,
        'records' => [[
            'id' => '91',
            'date' => $metric === 'income' && $basis === 'earning_period' ? '2026-05' : '2026-05-28',
            'description' => 'Synthetic household record',
            'amount' => $metric === 'bills' && $basis === 'due_date' ? null : '125000',
            'basis' => $basis,
            'status' => $metric === 'bills' ? 'paid' : null,
        ]],
    ];
} else {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';

    return true;
}

$contentRenderer = static function () use ($projectRoot, $report, $drilldown, $query, $errors): void {
    require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
        . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'reports.php';
};

require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
