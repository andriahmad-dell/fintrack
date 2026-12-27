<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class ConsumptionMySqlTarget
{
    public const TABLES = [
        'accounts',
        'balance_snapshots',
        'bill_series',
        'bills',
        'budget_line_items',
        'consumption_records',
        'income_records',
        'income_sources',
        'monthly_budgets',
        'salary_components',
        'transactions',
        'users',
    ];

    public static function connect(): PDO
    {
        if (
            getenv('FINTRACK_CONSUMPTION_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_CONSUMPTION_T019_APPROVED') !== '1'
            || getenv('FINTRACK_CONSUMPTION_DB_HOST') !== '127.0.0.1'
            || getenv('FINTRACK_CONSUMPTION_DB_PORT') !== '3306'
            || getenv('FINTRACK_CONSUMPTION_DB_DATABASE') !== 'fintrack_t019_consumption_test'
            || getenv('FINTRACK_CONSUMPTION_DB_USERNAME') !== 'fintrack_t019_test'
        ) {
            throw new RuntimeException('Consumption integration requires the separately approved loopback T019 target.');
        }
        $password = getenv('FINTRACK_CONSUMPTION_DB_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The T019 test credential is unavailable.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t019_consumption_test;charset=utf8mb4',
            'fintrack_t019_test',
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]
        );
        $identity = $pdo->query(
            'SELECT DATABASE(), CURRENT_USER(), CURRENT_ROLE(), @@port'
        )->fetch(PDO::FETCH_NUM);
        if (!is_array($identity)
            || $identity[0] !== 'fintrack_t019_consumption_test'
            || $identity[1] !== 'fintrack_t019_test@localhost'
            || strtoupper((string) $identity[2]) !== 'NONE'
            || (int) $identity[3] !== 3306) {
            throw new RuntimeException('The T019 connection identity is unsafe.');
        }
        $found = false;
        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', (string) $grant) === 1) {
                continue;
            }
            if (preg_match('/\bGRANT\s+(.+?)\s+ON\s+`?fintrack_t019_consumption_test`?\.\*/i', (string) $grant, $matches) !== 1
                || stripos((string) $grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('The T019 account has an unsafe grant.');
            }
            $privileges = array_map(
                static fn (string $privilege): string => strtoupper(trim($privilege)),
                explode(',', $matches[1])
            );
            sort($privileges);
            if ($found || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException('T019 requires exactly schema-scoped DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The T019 DML grant was not found.');
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $expected = self::TABLES;
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException('T019 table inventory mismatch.');
        }
        $engines = $pdo->query(
            "SELECT ENGINE FROM information_schema.TABLES "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES)
            || array_filter($engines, static fn ($engine): bool => $engine !== 'InnoDB') !== []) {
            throw new RuntimeException('All T019 tables must be InnoDB.');
        }
        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The T019 baseline is not empty: ' . $table);
            }
        }
    }
}
