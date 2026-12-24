<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\Money;
use FinTrack\Domain\Finance\SalaryComponent;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Http\Controllers\SalaryController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;

$root = dirname(__DIR__, 3);
$publicRoot = realpath($root . DIRECTORY_SEPARATOR . 'public');
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (is_string($path) && str_starts_with($path, '/assets/') && $publicRoot !== false) {
    $assetRoot = realpath($publicRoot . DIRECTORY_SEPARATOR . 'assets');
    $assetPath = realpath($publicRoot . DIRECTORY_SEPARATOR . ltrim($path, '/'));

    if (
        $assetRoot !== false
        && $assetPath !== false
        && is_file($assetPath)
        && str_starts_with($assetPath, $assetRoot . DIRECTORY_SEPARATOR)
    ) {
        return false;
    }
}

require $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_SESSION['user_id'] = '42';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

if (!isset($_SESSION['salary_fixture_records'])) {
    $_SESSION['salary_fixture_records'] = [new IncomeRecord(
        id: '12',
        ownerId: '42',
        incomeType: 'salary',
        sourceId: null,
        amount: '80000',
        earningPeriod: date('Y-m'),
        receivedDate: date('Y-m-d'),
        sourceName: 'Synthetic employer',
        notes: 'Synthetic browser fixture.',
        fiscalYear: null,
        fiscalQuarter: null,
        transactionId: null,
        seedSourceKey: null,
        seedPayloadHash: null,
        components: [
            new SalaryComponent('1', '42', '12', 'base_salary', '100000', null, null, null),
            new SalaryComponent('2', '42', '12', 'income_tax', '-20000', null, null, null),
        ]
    )];
}

$service = new class extends SalaryService {
    public function __construct()
    {
    }

    public function findForPeriod(string $ownerId, string $earningPeriod): array
    {
        return array_values(array_filter(
            $_SESSION['salary_fixture_records'],
            static fn (IncomeRecord $income): bool => $income->ownerId === $ownerId
                && $income->earningPeriod === $earningPeriod
        ));
    }

    public function create(string $ownerId, array $input): IncomeRecord
    {
        $id = (string) (100 + count($_SESSION['salary_fixture_records']));
        $income = new IncomeRecord(
            id: $id,
            ownerId: $ownerId,
            incomeType: 'salary',
            sourceId: null,
            amount: self::fixtureAmount($input['amount'] ?? null, 'amount', false),
            earningPeriod: (string) ($input['earning_period'] ?? date('Y-m')),
            receivedDate: self::optionalString($input, 'received_date'),
            sourceName: self::optionalString($input, 'source_name'),
            notes: self::optionalString($input, 'notes'),
            fiscalYear: null,
            fiscalQuarter: null,
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: []
        );
        $_SESSION['salary_fixture_records'][] = $income;

        return $income;
    }

    public function addComponent(string $ownerId, string $incomeId, array $input): IncomeRecord
    {
        foreach ($_SESSION['salary_fixture_records'] as $index => $income) {
            if ($income->ownerId !== $ownerId || $income->id !== $incomeId) {
                continue;
            }

            $components = $income->components;
            $components[] = new SalaryComponent(
                (string) (100 + count($components)),
                $ownerId,
                $incomeId,
                (string) ($input['component_type'] ?? 'synthetic'),
                self::fixtureAmount($input['amount'] ?? null, 'amount', true),
                self::optionalString($input, 'notes'),
                null,
                null
            );
            $updated = new IncomeRecord(
                id: $income->id,
                ownerId: $income->ownerId,
                incomeType: $income->incomeType,
                sourceId: $income->sourceId,
                amount: $income->amount,
                earningPeriod: $income->earningPeriod,
                receivedDate: $income->receivedDate,
                sourceName: $income->sourceName,
                notes: $income->notes,
                fiscalYear: $income->fiscalYear,
                fiscalQuarter: $income->fiscalQuarter,
                transactionId: $income->transactionId,
                seedSourceKey: $income->seedSourceKey,
                seedPayloadHash: $income->seedPayloadHash,
                components: $components
            );
            $_SESSION['salary_fixture_records'][$index] = $updated;

            return $updated;
        }

        throw new HttpException(404, 'The salary record was not found.');
    }

    private static function optionalString(array $input, string $field): ?string
    {
        $value = $input[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function fixtureAmount(mixed $value, string $field, bool $allowNegative): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new SalaryValidationException($field, 'Enter a whole-rupiah amount.');
        }

        try {
            $amount = (string) Money::fromIdr($value);
        } catch (InvalidArgumentException $exception) {
            throw new SalaryValidationException($field, 'Enter a whole-rupiah amount.', $exception);
        }

        if (!$allowNegative && str_starts_with($amount, '-')) {
            throw new SalaryValidationException($field, 'The salary summary amount cannot be negative.');
        }

        return $amount;
    }
};

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$body = [];

if (str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    $rawBody = file_get_contents('php://input');
    $decoded = json_decode($rawBody === false ? '' : $rawBody, true);
    $body = is_array($decoded) ? $decoded : [];
} elseif (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
    $body = $_POST;
}

$router = new Router(
    new ErrorHandler(),
    new SecurityMiddleware()
);
(new SalaryController($service))->registerRoutes($router);
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['_csrf'] ?? null);
$response = $router->dispatch(
    $method,
    (string) ($_SERVER['REQUEST_URI'] ?? '/'),
    [
        'session' => $_SESSION,
        'csrf_token' => $_SESSION['csrf_token'],
        'csrf_request_token' => is_string($requestToken) ? $requestToken : null,
        'query' => $_GET,
        'body' => $body,
    ]
);

http_response_code($response->status());

foreach ($response->headers() as $name => $value) {
    header($name . ': ' . $value);
}

echo $response->body();
