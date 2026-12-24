<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Bill;
use FinTrack\Domain\Finance\BillSeries;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (is_string($requestPath) && str_starts_with($requestPath, '/assets/')) {
    return false;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Location: /bills?month=2098-02');
    http_response_code(200);
    echo json_encode(['saved' => true], JSON_THROW_ON_ERROR);
    return;
}

$month = is_string($_GET['month'] ?? null) ? $_GET['month'] : '2098-02';
$csrfToken = str_repeat('c', 64);
$pageTitle = 'Bills';
$currentPage = 'bills';
$ownerId = '777';
$bills = [
    new Bill(
        id: '90001',
        ownerId: $ownerId,
        seriesId: null,
        name: 'Synthetic water bill',
        category: 'Utilities',
        recurrence: 'one_time',
        status: 'unpaid',
        dueDate: '2098-02-05',
        paidDate: null,
        actualAmount: null,
        paymentAccountId: null,
        paymentMethod: null,
        transactionId: null,
        notes: 'Synthetic review record.'
    ),
    new Bill(
        id: '90002',
        ownerId: $ownerId,
        seriesId: null,
        name: 'Synthetic internet bill',
        category: 'Internet',
        recurrence: 'one_time',
        status: 'paid',
        dueDate: '2098-01-31',
        paidDate: '2098-02-03',
        actualAmount: '45000',
        paymentAccountId: '902',
        paymentMethod: 'Synthetic transfer',
        transactionId: '901',
        notes: null,
        settlementNotes: 'Synthetic settlement history.'
    ),
];
$series = [
    new BillSeries(
        id: '90003',
        ownerId: $ownerId,
        name: 'Synthetic monthly rent',
        category: 'Housing',
        recurrence: 'monthly',
        status: 'active',
        anchorDueDate: '2098-01-31',
        anchorDay: 31,
        nextDueDate: '2098-02-28',
        notes: null
    ),
    new BillSeries(
        id: '90004',
        ownerId: $ownerId,
        name: 'Synthetic paused maintenance',
        category: 'Maintenance',
        recurrence: 'quarterly',
        status: 'paused',
        anchorDueDate: '2098-01-15',
        anchorDay: 15,
        nextDueDate: '2098-04-15',
        notes: null
    ),
];
$paymentAccounts = [
    [
        'id' => '902',
        'name' => 'Synthetic wallet',
        'account_type' => 'digital_wallet',
        'identifier_masked' => 'Ending 42',
    ],
];
$contentRenderer = static function () use ($month, $csrfToken, $bills, $series, $paymentAccounts): void {
    require dirname(__DIR__, 3) . '/src/http/views/bills.php';
};

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require dirname(__DIR__, 3) . '/src/http/views/layout.php';
