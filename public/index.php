<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\BudgetService;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\GoalService;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\LocalPayslipDocumentExtractor;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Domain\Consumption\ConsumptionService;
use FinTrack\Domain\Reports\ConsumptionReportService;
use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileImageValidator;
use FinTrack\Domain\Profile\ProfilePhotoStorage;
use FinTrack\Domain\Profile\ProfileService;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Rentals\RentalService;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Http\Controllers\AccountController;
use FinTrack\Http\Controllers\AuthController;
use FinTrack\Http\Controllers\BillController;
use FinTrack\Http\Controllers\BudgetController;
use FinTrack\Http\Controllers\ContributionController;
use FinTrack\Http\Controllers\GoalController;
use FinTrack\Http\Controllers\OtherIncomeController;
use FinTrack\Http\Controllers\ConsumptionController;
use FinTrack\Http\Controllers\PayslipController;
use FinTrack\Http\Controllers\ProfileController;
use FinTrack\Http\Controllers\ReportController;
use FinTrack\Http\Controllers\RentalController;
use FinTrack\Http\Controllers\SalaryController;
use FinTrack\Http\Controllers\ZakatController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Middleware\ProfileAccess;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\AccountRepository;
use FinTrack\Persistence\BudgetRepository;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Persistence\IncomeSourceRepository;
use FinTrack\Persistence\OtherIncomeRepository;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Persistence\ConsumptionRepository;
use FinTrack\Persistence\ProfileRepository;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Persistence\ZakatRepository;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;

$publicRoot = __DIR__;
$privateReleaseRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'fintrack-staging-private'
    . DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR . 'e546b93f';

require $privateReleaseRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$errorHandler = new ErrorHandler();
$authMiddleware = new AuthMiddleware();
$securityMiddleware = new SecurityMiddleware();

try {
    $authMiddleware->startSession();
    $csrfToken = $securityMiddleware->csrfToken($_SESSION);
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $body = [];

    if (str_contains($contentType, 'application/json')) {
        $rawBody = file_get_contents('php://input');

        try {
            $decodedBody = json_decode($rawBody === false ? '' : $rawBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'The request body is not valid JSON.');
        }

        if (!is_array($decodedBody)) {
            throw new HttpException(400, 'The request body must be an object.');
        }

        $body = $decodedBody;
    } elseif (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
        $body = $_POST;
    }

    $requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['_csrf'] ?? null);
    $databaseConfig = require $privateReleaseRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
        . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    $database = Database::connect($databaseConfig);
    $profileRepository = new ProfileRepository($database);
    $authentication = new AuthenticationService($profileRepository);
    $profileSession = new ProfileSession();
    $requestTarget = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    (new ProfileAccess($authMiddleware, $authentication))->authorize($requestTarget, $_SESSION);
    $profileConfig = require $privateReleaseRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
        . 'config' . DIRECTORY_SEPARATOR . 'profile.php';
    $profileService = new ProfileService(
        $profileRepository,
        new ProfileImageValidator(),
        new ProfilePhotoStorage($profileConfig['storage_root'], $publicRoot, $profileConfig['storage_enabled'])
    );
    $profileController = new ProfileController(
        $profileService,
        new PasswordService($profileRepository),
        $authMiddleware,
        $profileSession
    );
    $repository = new BudgetRepository($database);
    $service = new BudgetService($repository);
    $controller = new BudgetController($service, $authMiddleware);
    $billRepository = new BillRepository($database);
    $billService = new BillService($billRepository);
    $billController = new BillController($billService, $authMiddleware);
    $salaryRepository = new SalaryRepository($database);
    $salaryService = new SalaryService($salaryRepository);
    $salaryController = new SalaryController($salaryService, $authMiddleware);
    $incomeSourceRepository = new IncomeSourceRepository($database);
    $incomeSourceService = new IncomeSourceService($incomeSourceRepository);
    $otherIncomeRepository = new OtherIncomeRepository($database);
    $otherIncomeService = new OtherIncomeService($otherIncomeRepository);
    $otherIncomeController = new OtherIncomeController($otherIncomeService, $incomeSourceService, $authMiddleware);
    $accountRepository = new AccountRepository($database);
    $accountService = new AccountService($accountRepository);
    $accountController = new AccountController($accountService, $authMiddleware);
    $reportRepository = new ReportRepository($database);
    $reportService = new ReportService($reportRepository);
    $reportController = new ReportController($reportService, $authMiddleware);
    $rentalController = new RentalController(new RentalService(new RentalRepository($database)), $authMiddleware, $billService);
    $goalService = new GoalService(new GoalRepository($database));
    $goalController = new GoalController($goalService, $authMiddleware);
    $contributionRepository = new ContributionRepository($database);
    $contributionService = new ContributionService($contributionRepository);
    $zakatService = new ZakatWorkflowService(new ZakatRepository($database), $contributionService);
    $contributionController = new ContributionController(
        $contributionService,
        new RecordCorrectionService($contributionRepository),
        $billService,
        $authMiddleware,
        $goalService,
        $zakatService
    );
    $zakatController = new ZakatController($zakatService, $authMiddleware);
    $payslipConfig = require $privateReleaseRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
        . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
    $payslipFiles = new PayslipFileService(
        $payslipConfig['storage_root'],
        $publicRoot
    );
    $payslipRepository = new PayslipReviewRepository($database);
    $payslipExtraction = new PayslipExtractionService(new LocalPayslipDocumentExtractor(
        $payslipConfig['tesseract_binary'],
        $payslipConfig['poppler_binary']
    ));
    $payslipService = new PayslipReviewService(
        $payslipRepository,
        $payslipFiles,
        $payslipExtraction,
        $salaryService
    );
    $payslipController = new PayslipController(
        $payslipService,
        $payslipConfig['uploads_enabled'],
        $authMiddleware
    );
    $consumptionRepository = new ConsumptionRepository($database);
    $consumptionController = new ConsumptionController(
        new ConsumptionService($consumptionRepository),
        new ConsumptionReportService($consumptionRepository),
        $authMiddleware
    );
    $router = new Router($errorHandler, $securityMiddleware);
    (new AuthController($authentication, $profileSession))->registerRoutes($router);
    $profileController->registerRoutes($router);
    $controller->registerRoutes($router);
    $billController->registerRoutes($router);
    $salaryController->registerRoutes($router);
    $otherIncomeController->registerRoutes($router);
    $accountController->registerRoutes($router);
    $reportController->registerRoutes($router);
    $rentalController->registerRoutes($router);
    $goalController->registerRoutes($router);
    $contributionController->registerRoutes($router);
    $zakatController->registerRoutes($router);
    $payslipController->registerRoutes($router);
    $consumptionController->registerRoutes($router);
    $response = $router->dispatch(
        $method,
        $requestTarget,
        [
            'session' => $_SESSION,
            'csrf_token' => $csrfToken,
            'csrf_request_token' => is_string($requestToken) ? $requestToken : null,
            'query' => $_GET,
            'body' => $body,
            'files' => $_FILES,
        ]
    );
} catch (Throwable $exception) {
    $response = $errorHandler->toResponse($exception);
}

http_response_code($response->status());

foreach ($response->headers() as $name => $value) {
    header($name . ': ' . $value);
}

echo $response->body();
