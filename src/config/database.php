<?php

declare(strict_types=1);

$requiredEnvironmentValue = static function (string $name, bool $allowEmpty = false): string {
    $value = getenv($name);

    if ($value === false || (!$allowEmpty && trim($value) === '')) {
        throw new RuntimeException(sprintf('Required database setting %s is missing.', $name));
    }

    return $value;
};

$host = $requiredEnvironmentValue('DB_HOST');
$database = $requiredEnvironmentValue('DB_DATABASE');
$username = $requiredEnvironmentValue('DB_USERNAME');
$password = $requiredEnvironmentValue('DB_PASSWORD', true);
$charset = $requiredEnvironmentValue('DB_CHARSET');
$port = filter_var(
    $requiredEnvironmentValue('DB_PORT'),
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 65535]]
);

if ($port === false) {
    throw new InvalidArgumentException('DB_PORT must be an integer between 1 and 65535.');
}

foreach (['DB_HOST' => $host, 'DB_DATABASE' => $database] as $name => $value) {
    if (strpbrk($value, ";\0") !== false || trim($value) !== $value || preg_match('/\s/', $value) === 1) {
        throw new InvalidArgumentException(sprintf('%s contains invalid DSN characters.', $name));
    }
}

if (preg_match('/\A[A-Za-z0-9_]+\z/', $charset) !== 1) {
    throw new InvalidArgumentException('DB_CHARSET contains invalid characters.');
}

return [
    'dsn' => sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $host,
        $port,
        $database,
        $charset
    ),
    'username' => $username,
    'password' => $password,
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ],
];
