<?php

declare(strict_types=1);

use FinTrack\Persistence\Database;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (getenv('FINTRACK_MYSQL_INTEGRATION') !== '1') {
    fwrite(STDERR, "Set FINTRACK_MYSQL_INTEGRATION=1 to opt in to the local MySQL check.\n");
    exit(2);
}

$config = require dirname(__DIR__, 2) . '/src/config/database.php';
$connect = static fn (): PDO => new PDO(
    $config['dsn'],
    $config['username'],
    $config['password'],
    $config['options']
);
$assertTarget = static function (PDO $pdo): void {
    $identity = $pdo->query(
        'SELECT DATABASE() AS selected_database, CURRENT_USER() AS effective_user'
    )->fetch(PDO::FETCH_ASSOC);

    if (
        !is_array($identity)
        || $identity['selected_database'] !== 'fintrack_t009_test'
        || $identity['effective_user'] !== 'fintrack_test@localhost'
    ) {
        throw new RuntimeException('The integration connection is not the dedicated local test target.');
    }

    $table = $pdo->query(
        "SELECT ENGINE FROM information_schema.TABLES "
        . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND TABLE_TYPE = 'BASE TABLE'"
    )->fetchColumn();

    if ($table !== 'InnoDB') {
        throw new RuntimeException('The users table is missing or is not transactional InnoDB storage.');
    }
};

$token = bin2hex(random_bytes(16));
$commitEmail = 'fintrack-mysql-commit-' . $token . '@example.invalid';
$rollbackEmail = 'fintrack-mysql-rollback-' . $token . '@example.invalid';
$createdRows = [];
$rollbackObserved = false;
$failure = null;
$cleanupFailure = null;

try {
    $pdo = $connect();
    $assertTarget($pdo);

    foreach ([$commitEmail, $rollbackEmail] as $email) {
        $statement = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);

        if ($statement->fetchColumn() !== false) {
            throw new RuntimeException('A generated synthetic fixture identifier already exists.');
        }
    }

    $database = Database::connect($config);
    $insertFixture = static function (Database $connection, string $email) use (&$createdRows): int {
        $connection->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created_at)',
            [
                'email' => $email,
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
            ]
        );

        $row = $connection->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => $email]);

        if ($row === null) {
            throw new RuntimeException('The synthetic fixture row could not be identified.');
        }

        $id = (int) $row['id'];
        $createdRows[] = ['id' => $id, 'email' => $email];

        return $id;
    };

    $committedId = $database->transaction(
        static fn (Database $connection): int => $insertFixture($connection, $commitEmail)
    );

    $freshReader = $connect();
    $assertTarget($freshReader);
    $committedRow = $freshReader->prepare('SELECT id FROM users WHERE email = :email');
    $committedRow->execute(['email' => $commitEmail]);
    $persistedId = $committedRow->fetchColumn();

    if ($persistedId === false || (int) $persistedId !== $committedId) {
        throw new RuntimeException('The committed row was not visible on a fresh connection.');
    }
    $freshReader = null;

    try {
        $database->transaction(
            static function (Database $connection) use ($insertFixture, $rollbackEmail): void {
                $insertFixture($connection, $rollbackEmail);
                throw new RuntimeException('intentional synthetic rollback');
            }
        );
        throw new RuntimeException('The intentional transaction exception did not propagate.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'intentional synthetic rollback') {
            throw $exception;
        }

        $rollbackObserved = true;
    }

    $freshReader = $connect();
    $assertTarget($freshReader);
    $rolledBackRow = $freshReader->prepare('SELECT id FROM users WHERE email = :email');
    $rolledBackRow->execute(['email' => $rollbackEmail]);

    if ($rolledBackRow->fetchColumn() !== false) {
        throw new RuntimeException('The rolled-back row was visible on a fresh connection.');
    }
    $freshReader = null;

    if (!$rollbackObserved) {
        throw new RuntimeException('The intentional rollback was not observed.');
    }
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    try {
        if ($createdRows !== []) {
            $cleanup = $connect();
            $assertTarget($cleanup);

            foreach ($createdRows as $row) {
                $statement = $cleanup->prepare('DELETE FROM users WHERE id = :id AND email = :email');
                $statement->execute(['id' => $row['id'], 'email' => $row['email']]);
            }

            foreach ($createdRows as $row) {
                $statement = $cleanup->prepare('SELECT id FROM users WHERE id = :id AND email = :email');
                $statement->execute(['id' => $row['id'], 'email' => $row['email']]);

                if ($statement->fetchColumn() !== false) {
                    throw new RuntimeException('A synthetic fixture row was not cleaned up.');
                }
            }
        }
    } catch (Throwable $exception) {
        $cleanupFailure = $exception;
    }
}

if ($failure !== null || $cleanupFailure !== null) {
    $reportedFailure = $failure ?? $cleanupFailure;
    fwrite(
        STDERR,
        'MySQL transaction check failed: ' . get_class($reportedFailure) . ' (code '
        . (string) $reportedFailure->getCode() . ").\n"
    );
    exit(1);
}

echo "PASS: commit persisted across a fresh connection; intentional exception propagated and rollback left no row; synthetic fixtures cleaned up.\n";
