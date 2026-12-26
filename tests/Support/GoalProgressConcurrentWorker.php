<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\GoalService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\GoalRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\GoalMySqlTarget;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if ($argc !== 5 || preg_match('/\A[1-9][0-9]*\z/', $argv[1]) !== 1
    || preg_match('/\A[1-9][0-9]*\z/', $argv[2]) !== 1
    || preg_match('/\A127\.0\.0\.1:[0-9]+\z/', $argv[3]) !== 1
    || preg_match('/\A[0-9a-f]{32}\z/', $argv[4]) !== 1) {
    exit(1);
}

$socket = stream_socket_client('tcp://' . $argv[3], $errorCode, $errorMessage, 5);
if ($socket === false) {
    exit(1);
}

try {
    $pdo = GoalMySqlTarget::connect();
    $connectionId = (string) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
    if (fwrite($socket, $argv[4] . ':' . $connectionId . "\n") === false) {
        exit(1);
    }
    $service = new GoalService(new GoalRepository(new Database($pdo)));
    try {
        $service->addEntry($argv[1], $argv[2], ['date' => '2026-02-01', 'amount' => '50']);
        fwrite($socket, "PERSISTED\n");
    } catch (HttpException $exception) {
        fwrite($socket, 'HTTP:' . $exception->statusCode() . "\n");
    }
} catch (Throwable $exception) {
    fwrite($socket, "WORKER_ERROR\n");
    exit(1);
} finally {
    fclose($socket);
}
