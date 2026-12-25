<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\IncomeSource;
use FinTrack\Domain\Finance\IncomeSourceConflictException;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Http\Controllers\OtherIncomeController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\IncomeSourceRepository;
use FinTrack\Persistence\OtherIncomeRepository;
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
$_SESSION['other_income_fixture_sources'] ??= [];
$_SESSION['other_income_fixture_records'] ??= [];

$sourceRepository = new class extends IncomeSourceRepository {
    public function __construct()
    {
    }

    public function findAllByOwner(string $ownerId): array
    {
        $sources = array_values(array_filter(
            $_SESSION['other_income_fixture_sources'],
            static fn (IncomeSource $source): bool => $source->ownerId === $ownerId
        ));
        usort(
            $sources,
            static fn (IncomeSource $left, IncomeSource $right): int => strcmp($left->name, $right->name)
                ?: strcmp($left->id, $right->id)
        );

        return $sources;
    }

    public function findByOwnerAndId(string $ownerId, string $sourceId): ?IncomeSource
    {
        foreach ($_SESSION['other_income_fixture_sources'] as $source) {
            if ($source->ownerId === $ownerId && $source->id === $sourceId) {
                return $source;
            }
        }

        return null;
    }

    public function create(string $ownerId, string $name): IncomeSource
    {
        foreach ($_SESSION['other_income_fixture_sources'] as $existing) {
            if ($existing->ownerId === $ownerId && strtolower($existing->name) === strtolower($name)) {
                throw new IncomeSourceConflictException('name');
            }
        }

        $id = (string) (10 + count($_SESSION['other_income_fixture_sources']));
        $source = new IncomeSource($id, $ownerId, $name, 'active');
        $_SESSION['other_income_fixture_sources'][] = $source;

        return $source;
    }

    public function setStatus(string $ownerId, string $sourceId, string $status): IncomeSource
    {
        foreach ($_SESSION['other_income_fixture_sources'] as $index => $source) {
            if ($source->ownerId !== $ownerId || $source->id !== $sourceId) {
                continue;
            }

            $updated = new IncomeSource($source->id, $source->ownerId, $source->name, $status);
            $_SESSION['other_income_fixture_sources'][$index] = $updated;

            return $updated;
        }

        throw new HttpException(404, 'The income source was not found.');
    }
};

$incomeRepository = new class ($sourceRepository) extends OtherIncomeRepository {
    public function __construct(private readonly IncomeSourceRepository $sources)
    {
    }

    public function findForPeriod(string $ownerId, string $period, string $basis): array
    {
        $start = new DateTimeImmutable($period . '-01');
        $end = $start->modify('+1 month')->format('Y-m-d');
        $startDate = $start->format('Y-m-d');

        return array_values(array_filter(
            $_SESSION['other_income_fixture_records'],
            static function (IncomeRecord $record) use ($ownerId, $period, $basis, $startDate, $end): bool {
                if ($record->ownerId !== $ownerId || $record->incomeType !== 'other') {
                    return false;
                }

                if ($basis === 'earning_period') {
                    return $record->earningPeriod === $period;
                }

                return $record->receivedDate !== null
                    && $record->receivedDate >= $startDate
                    && $record->receivedDate < $end;
            }
        ));
    }

    public function create(string $ownerId, array $values): IncomeRecord
    {
        $source = $this->sources->findByOwnerAndId($ownerId, $values['source_id']);

        if ($source === null || $source->status !== 'active') {
            throw new HttpException(422, 'Select an active income source.');
        }

        $id = (string) (100 + count($_SESSION['other_income_fixture_records']));
        $income = new IncomeRecord(
            id: $id,
            ownerId: $ownerId,
            incomeType: 'other',
            sourceId: $source->id,
            amount: $values['amount'],
            earningPeriod: $values['earning_period'],
            receivedDate: $values['received_date'],
            sourceName: $source->name,
            notes: $values['notes'],
            fiscalYear: $values['fiscal_year'],
            fiscalQuarter: $values['fiscal_quarter'],
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: []
        );
        $_SESSION['other_income_fixture_records'][] = $income;

        return $income;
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

$router = new Router(new ErrorHandler(), new SecurityMiddleware());
(new OtherIncomeController(
    new OtherIncomeService($incomeRepository),
    new IncomeSourceService($sourceRepository)
))->registerRoutes($router);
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
