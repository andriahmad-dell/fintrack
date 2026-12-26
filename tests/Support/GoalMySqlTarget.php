<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class GoalMySqlTarget
{
    private const TABLES = [
        'accounts', 'balance_snapshots', 'budget_line_items', 'goal_progress_entries', 'goals',
        'income_records', 'income_sources', 'monthly_budgets', 'record_change_audit', 'salary_components', 'transactions', 'users',
    ];

    public static function connect(): PDO
    {
        if (getenv('FINTRACK_GOAL_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_GOAL_T013_APPROVED') !== '1'
            || getenv('FINTRACK_GOAL_DB_HOST') !== '127.0.0.1'
            || getenv('FINTRACK_GOAL_DB_PORT') !== '3306'
            || getenv('FINTRACK_GOAL_DB_DATABASE') !== 'fintrack_t013_goals_test'
            || getenv('FINTRACK_GOAL_DB_USERNAME') !== 'fintrack_t013_test') {
            throw new RuntimeException('Goal integration requires the separately approved loopback T013 target.');
        }
        $password = getenv('FINTRACK_GOAL_DB_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The goal test password is not set.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t013_goals_test;charset=utf8mb4',
            'fintrack_t013_test',
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $identity = $pdo->query('SELECT DATABASE() AS selected_schema, CURRENT_USER() AS effective_account, CURRENT_ROLE() AS active_roles, @@port AS server_port')->fetch();
        if (!is_array($identity) || $identity['selected_schema'] !== 'fintrack_t013_goals_test'
            || $identity['effective_account'] !== 'fintrack_t013_test@localhost'
            || strtoupper((string) $identity['active_roles']) !== 'NONE' || (int) $identity['server_port'] !== 3306) {
            throw new RuntimeException('The goal test connection identity is unsafe.');
        }
        $found = false;
        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (!is_string($grant) || stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('The goal test grants are unsafe.');
            }
            $grant = str_replace(['\\_', '\\%'], ['_', '%'], $grant);
            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) === 1) {
                continue;
            }
            if (preg_match('/\bGRANT\s+(.+?)\s+ON\s+`?fintrack_t013_goals_test`?\.\*/i', $grant, $matches) !== 1) {
                throw new RuntimeException('The goal account has a grant outside the isolated schema.');
            }
            $privileges = array_map(static fn (string $value): string => strtoupper(trim($value)), explode(',', $matches[1]));
            sort($privileges);
            if ($found || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException('The goal account requires only schema-level DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The goal schema DML grant was not found.');
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $expected = self::TABLES;
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException(sprintf(
                'The T013 schema inventory differs. Missing: %s. Extra: %s.',
                implode(', ', array_diff($expected, $tables)) ?: '(none)',
                implode(', ', array_diff($tables, $expected)) ?: '(none)'
            ));
        }
        $engines = $pdo->query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\'')->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES) || array_filter($engines, static fn ($engine): bool => $engine !== 'InnoDB') !== []) {
            throw new RuntimeException('The goal test schema must contain only InnoDB tables.');
        }
        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The goal test schema is not empty.');
            }
        }
    }
}
