<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\LocalPayslipDocumentExtractor;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Tests\Support\PayslipMySqlTarget;

$projectRoot = dirname(__DIR__, 3);
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

if (
    $argc !== 6
    || preg_match('/\A[1-9][0-9]{0,19}\z/', $argv[1]) !== 1
    || preg_match('/\A[1-9][0-9]{0,19}\z/', $argv[2]) !== 1
    || !str_starts_with($argv[3], sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-concurrent-')
    || !str_starts_with($argv[4], sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-concurrent-')
    || !str_starts_with($argv[5], sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-concurrent-')
) {
    fwrite(STDERR, "Invalid synthetic approval worker arguments.\n");
    exit(2);
}

$connection = PayslipMySqlTarget::connect();
$database = new Database($connection['pdo']);
$salaryService = new SalaryService(new SalaryRepository($database));
$payslipConfig = require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
    . 'config' . DIRECTORY_SEPARATOR . 'payslip.php';
$files = new PayslipFileService(
    $argv[3],
    $projectRoot . DIRECTORY_SEPARATOR . 'public'
);
$service = new PayslipReviewService(
    new PayslipReviewRepository($database),
    $files,
    new PayslipExtractionService(new LocalPayslipDocumentExtractor(
        $payslipConfig['tesseract_binary'],
        $payslipConfig['poppler_binary']
    )),
    $salaryService
);

fwrite(STDOUT, "READY\n");
fflush(STDOUT);
$readyWritten = file_put_contents($argv[4], "ready\n", LOCK_EX);

if ($readyWritten !== 6) {
    fwrite(STDERR, "The synthetic approval worker could not signal readiness.\n");
    exit(4);
}

$startDeadline = microtime(true) + 30;
$startReceived = false;

while (microtime(true) < $startDeadline) {
    clearstatcache(true, $argv[5]);

    if (is_file($argv[5])) {
        $startReceived = true;
        break;
    }

    usleep(20_000);
}

if (!$startReceived) {
    fwrite(STDERR, "The synthetic concurrent-approval start marker was not created in time.\n");
    exit(3);
}

$result = $service->approve($argv[1], $argv[2], true);
fwrite(STDOUT, json_encode([
    'salary_id' => $result['income']->id,
    'created' => $result['created'],
], JSON_THROW_ON_ERROR) . "\n");
