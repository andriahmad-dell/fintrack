<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$projectRoot = dirname(__DIR__);
$privateStorage = getenv('FINTRACK_PRIVATE_STORAGE_PATH');

if (
    !is_string($privateStorage)
    || trim($privateStorage) === ''
    || (
        !str_starts_with($privateStorage, DIRECTORY_SEPARATOR)
        && preg_match('/\A[A-Za-z]:[\\\\\/]/', $privateStorage) !== 1
    )
) {
    fwrite(STDERR, "FINTRACK_PRIVATE_STORAGE_PATH must point to verified private storage.\n");
    exit(1);
}

if (DIRECTORY_SEPARATOR === '\\' && getenv('FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED') !== '1') {
    fwrite(STDERR, "Windows private-storage permissions must be verified before cleanup.\n");
    exit(1);
}

if (
    strtolower((string) getenv('APP_ENV')) === 'production'
    && getenv('FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED') !== '1'
) {
    fwrite(STDERR, "Production payslip cleanup is disabled until hosting capability is verified.\n");
    exit(1);
}

require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\LocalPayslipDocumentExtractor;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Persistence\SalaryRepository;

$databaseConfig = require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'config' . DIRECTORY_SEPARATOR . 'database.php';
$payslipConfig = require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
$database = Database::connect($databaseConfig);
$salaryService = new SalaryService(new SalaryRepository($database));
$files = new PayslipFileService($payslipConfig['storage_root'], $projectRoot . DIRECTORY_SEPARATOR . 'public');
$service = new PayslipReviewService(
    new PayslipReviewRepository($database),
    $files,
    new PayslipExtractionService(new LocalPayslipDocumentExtractor(
        $payslipConfig['tesseract_binary'],
        $payslipConfig['poppler_binary']
    )),
    $salaryService
);
$result = $service->cleanupExpired();

fwrite(
    STDOUT,
    sprintf(
        "Payslip cleanup examined %d row(s): %d deleted, %d retained, %d pending retry.\n",
        $result['examined'],
        $result['deleted'],
        $result['retained'],
        $result['pending']
    )
);

exit($result['pending'] > 0 ? 1 : 0);
