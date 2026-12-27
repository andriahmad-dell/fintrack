<?php

declare(strict_types=1);

use FinTrack\Domain\Profile\InitialPasswordService;
use FinTrack\Domain\Profile\ProfileValidationException;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ProfileRepository;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Run the interactive profile provisioning command with an existing user ID.\n");
    exit(1);
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

try {
    $input = stream_get_contents(STDIN);
    $payload = json_decode(is_string($input) ? $input : '', true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_diff(array_keys($payload), ['password', 'confirmation']) !== []) {
        throw new RuntimeException('Invalid provisioning input.');
    }
    $config = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    $service = new InitialPasswordService(new ProfileRepository(Database::connect($config)));
    $service->provision($argv[1], $payload['password'] ?? null, $payload['confirmation'] ?? null);
    fwrite(STDOUT, "Initial password provisioned.\n");
} catch (ProfileValidationException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
} catch (Throwable $exception) {
    error_log('Profile provisioning failed: ' . get_class($exception));
    fwrite(STDERR, "Provisioning failed; the user may be unavailable or already provisioned.\n");
    exit(1);
}
