<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);

if (!defined('FINTRACK_ROOT')) {
    define('FINTRACK_ROOT', $projectRoot);
}

$autoloadPath = FINTRACK_ROOT . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

if (!is_file($autoloadPath)) {
    throw new RuntimeException('Composer autoloader not found; run composer install.');
}

require_once $autoloadPath;
