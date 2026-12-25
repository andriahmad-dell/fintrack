<?php

declare(strict_types=1);

$environment = getenv('APP_ENV');
$uploadFlag = getenv('FINTRACK_PAYSLIP_UPLOADS_ENABLED') === '1';
$hostingVerified = getenv('FINTRACK_PAYSLIP_HOSTING_CAPABILITIES_VERIFIED') === '1';
$storageAclVerified = DIRECTORY_SEPARATOR !== '\\'
    || getenv('FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED') === '1';
$configuredStoragePath = getenv('FINTRACK_PRIVATE_STORAGE_PATH');
$storagePath = is_string($configuredStoragePath) && trim($configuredStoragePath) !== ''
    ? $configuredStoragePath
    : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-storage';
$storageIsExplicitAndAbsolute = is_string($configuredStoragePath)
    && trim($configuredStoragePath) !== ''
    && (
        str_starts_with($configuredStoragePath, DIRECTORY_SEPARATOR)
        || preg_match('/\A[A-Za-z]:[\\\\\/]/', $configuredStoragePath) === 1
    );
$isNonProductionEnvironment = is_string($environment)
    && trim($environment) !== ''
    && strtolower($environment) !== 'production';

return [
    'uploads_enabled' => $uploadFlag
        && $storageIsExplicitAndAbsolute
        && $storageAclVerified
        && ($isNonProductionEnvironment || ($environment === 'production' && $hostingVerified)),
    'storage_root' => $storagePath,
    'tesseract_binary' => getenv('FINTRACK_TESSERACT_PATH') ?: 'tesseract',
    'poppler_binary' => getenv('FINTRACK_PDFTOPPM_PATH') ?: 'pdftoppm',
];
