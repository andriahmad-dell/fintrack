<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class ZakatMySqlTarget
{
    private const TABLES = [
        'accounts', 'balance_snapshots', 'bill_series', 'bills', 'budget_line_items',
        'contribution_audit', 'contributions', 'goal_progress_entries', 'goals', 'income_records',
        'income_sources', 'monthly_budgets', 'rental_charges', 'rental_cost_allocations', 'rental_costs',
        'rental_deposit_movements', 'rental_deposits', 'rental_leases', 'rental_movements', 'rental_properties',
        'rental_rent_payments', 'rental_tenants', 'rental_vacancies', 'report_periods', 'salary_components',
        'transactions', 'users', 'zakat_estimates', 'zakat_income_source_assignments', 'zakat_settings',
    ];

    private const MIGRATIONS = [
        '001_initial_schema.sql', '003_bills.sql', '006_rentals.sql', '007_goals.sql',
        '008_contributions.sql', '010_report_periods.sql', '013_income_void_status.sql',
        '014_bill_cancellation_status.sql', '016_zakat_estimates.sql',
    ];

    public static function connect(): PDO
    {
        foreach ([
            'FINTRACK_ZAKAT_MYSQL_INTEGRATION' => '1',
            'FINTRACK_ZAKAT_T017_APPROVED' => '1',
            'FINTRACK_ZAKAT_DB_HOST' => '127.0.0.1',
            'FINTRACK_ZAKAT_DB_PORT' => '3306',
            'FINTRACK_ZAKAT_DB_DATABASE' => 'fintrack_t017_zakat_test',
            'FINTRACK_ZAKAT_DB_USERNAME' => 'fintrack_t017_test',
        ] as $key => $expected) {
            if (getenv($key) !== $expected) {
                throw new RuntimeException('The isolated T017 target is not explicitly configured and approved.');
            }
        }
        $password = getenv('FINTRACK_ZAKAT_DB_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The T017 test password is not set.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t017_zakat_test;charset=utf8mb4',
            'fintrack_t017_test',
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $identity = $pdo->query('SELECT DATABASE(), CURRENT_USER(), CURRENT_ROLE(), @@port')->fetch(PDO::FETCH_NUM);
        if (!is_array($identity) || array_slice($identity, 0, 3) !== ['fintrack_t017_zakat_test', 'fintrack_t017_test@localhost', 'NONE']
            || (int) $identity[3] !== 3306) {
            throw new RuntimeException('The T017 connection identity is unsafe.');
        }
        $found = false;
        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            $grant = str_replace(['\\_', '\\%'], ['_', '%'], (string) $grant);
            if (preg_match("/\\AGRANT USAGE ON \\*\\.\\* TO [`']fintrack_t017_test[`']@[`']localhost[`']\\z/i", $grant) === 1) {
                continue;
            }
            if (preg_match("/\\AGRANT ([A-Z, ]+) ON `fintrack_t017_zakat_test`\\.\\* TO [`']fintrack_t017_test[`']@[`']localhost[`']\\z/i", $grant, $matches) !== 1) {
                throw new RuntimeException('The T017 account has an unsafe grant.');
            }
            $privileges = array_map(static fn (string $value): string => strtoupper(trim($value)), explode(',', $matches[1]));
            sort($privileges);
            if ($found || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException('T017 requires exactly schema-scoped DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The T017 DML grant was not found.');
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $expected = self::TABLES;
        sort($tables);
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException('T017 inventory mismatch; missing: ' . implode(', ', array_diff($expected, $tables))
                . '; extra: ' . implode(', ', array_diff($tables, $expected)));
        }
        $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES) || array_filter($engines, static fn ($value): bool => $value !== 'InnoDB') !== []) {
            throw new RuntimeException('All T017 tables must be InnoDB base tables.');
        }
        self::assertSchema($pdo);
        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The T017 baseline is not empty: ' . $table);
            }
        }
    }

    private static function assertSchema(PDO $pdo): void
    {
        $column = $pdo->prepare(
            'SELECT COLUMN_TYPE, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
        );
        $definitions = [
            'zakat_settings.owner_id' => ['bigint unsigned', 'NO', ''],
            'zakat_settings.salary_rate' => ['varchar(29)', 'NO', ''],
            'zakat_settings.rental_rate' => ['varchar(29)', 'NO', ''],
            'zakat_settings.custom_rate' => ['varchar(29)', 'YES', ''],
            'zakat_settings.basis' => ["enum('earning_period','received_date')", 'NO', ''],
            'zakat_settings.threshold_amount' => ['decimal(20,0) unsigned', 'NO', ''],
            'zakat_settings.deduction_amount' => ['decimal(20,0) unsigned', 'NO', ''],
            'zakat_income_source_assignments.owner_id' => ['bigint unsigned', 'NO', ''],
            'zakat_income_source_assignments.income_record_id' => ['bigint unsigned', 'NO', ''],
            'zakat_income_source_assignments.source_id' => ['bigint unsigned', 'NO', ''],
            'zakat_estimates.id' => ['bigint unsigned', 'NO', 'auto_increment'],
            'zakat_estimates.owner_id' => ['bigint unsigned', 'NO', ''],
            'zakat_estimates.period' => ['char(7)', 'NO', ''],
            'zakat_estimates.source_breakdown' => ['json', 'NO', ''],
            'zakat_estimates.assumptions' => ['json', 'NO', ''],
            'zakat_estimates.formula' => ['text', 'NO', ''],
            'zakat_estimates.result' => ['decimal(20,0) unsigned', 'NO', ''],
            'zakat_estimates.prior_payments_applied' => ['json', 'NO', ''],
            'zakat_estimates.status' => ["enum('current','superseded')", 'NO', ''],
            'zakat_estimates.current_period' => ['char(7)', 'YES', 'STORED GENERATED'],
            'income_records.status' => ["enum('active','void')", 'NO', ''],
            'bills.status' => ["enum('scheduled','unpaid','paid','cancelled')", 'NO', ''],
            'contributions.category' => ["enum('zakat','infaq','sadaqah','waqf','other')", 'NO', ''],
        ];
        foreach ($definitions as $name => $expected) {
            [$table, $field] = explode('.', $name);
            $column->execute(['table' => $table, 'column' => $field]);
            $actual = $column->fetch(PDO::FETCH_NUM);
            if (!is_array($actual) || array_slice($actual, 0, 3) !== $expected) {
                throw new RuntimeException('T017 column mismatch: ' . $name);
            }
            if ($name === 'zakat_estimates.current_period' && !self::isCurrentPeriodExpression((string) $actual[3])) {
                throw new RuntimeException('T017 current-period generation expression differs.');
            }
        }
        self::assertMigrationObjects($pdo);
    }

    public static function isCurrentPeriodExpression(string $expression): bool
    {
        $expression = strtolower($expression);
        $expression = str_replace("\\'", "'", $expression);
        $expression = str_replace(['`', ' ', '(', ')', '_utf8mb4', '_ascii'], '', $expression);
        return $expression === "casewhenstatus='current'thenperiodelsenullend";
    }

    private static function assertMigrationObjects(PDO $pdo): void
    {
        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'persistence'
            . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR;
        $foreign = $pdo->prepare(
            'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE '
            . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :name ORDER BY ORDINAL_POSITION'
        );
        $rules = $pdo->prepare(
            'SELECT UPDATE_RULE, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS '
            . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :name'
        );
        $index = $pdo->prepare(
            'SELECT COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :name ORDER BY SEQ_IN_INDEX'
        );
        foreach ([
            'zakat_settings' => ['owner_id'],
            'zakat_income_source_assignments' => ['owner_id', 'income_record_id'],
            'zakat_estimates' => ['id'],
        ] as $table => $columns) {
            $index->execute(['table' => $table, 'name' => 'PRIMARY']);
            $rows = $index->fetchAll(PDO::FETCH_NUM);
            $expected = array_map(static fn (string $field): array => [$field, 0], $columns);
            foreach ($rows as &$row) {
                $row[1] = (int) $row[1];
            }
            unset($row);
            if ($rows !== $expected) {
                throw new RuntimeException('T017 primary key mismatch: ' . $table);
            }
        }
        $check = $pdo->prepare(
            "SELECT ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = :table AND CONSTRAINT_NAME = :name AND CONSTRAINT_TYPE = 'CHECK'"
        );
        $expectedColumns = [];
        foreach (self::MIGRATIONS as $migration) {
            $sql = file_get_contents($root . $migration);
            if ($sql === false) {
                throw new RuntimeException('Cannot read migration: ' . $migration);
            }
            foreach (explode(';', $sql) as $statement) {
                if (preg_match('/\\b(?:CREATE|ALTER) TABLE\\s+(\\w+)/i', $statement, $tableMatch) !== 1) {
                    continue;
                }
                $table = $tableMatch[1];
                if (preg_match('/\\bCREATE TABLE/i', $statement) === 1) {
                    preg_match_all('/^\\s{4}`?(\\w+)`?\\s+(?:BIGINT|VARCHAR|ENUM|DECIMAL|DATE|DATETIME|CHAR|SMALLINT|TINYINT|TEXT|JSON)\\b/im', $statement, $columns);
                    $expectedColumns[$table] = $columns[1];
                } else {
                    preg_match_all('/\\bADD COLUMN\\s+`?(\\w+)`?/i', $statement, $columns);
                    foreach ($columns[1] as $field) {
                        $expectedColumns[$table][] = $field;
                    }
                }
                preg_match_all('/CONSTRAINT\\s+(fk_\\w+)\\s+FOREIGN KEY\\s*\\(([^)]+)\\)\\s+REFERENCES\\s+(\\w+)\\s*\\(([^)]+)\\)/is', $statement, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $local = self::names($match[2]);
                    $remote = self::names($match[4]);
                    if (count($local) !== count($remote)) {
                        throw new RuntimeException('Invalid migration foreign key: ' . $match[1]);
                    }
                    $expected = [];
                    foreach ($local as $position => $field) {
                        $expected[] = [$field, $match[3], $remote[$position]];
                    }
                    $foreign->execute(['table' => $table, 'name' => $match[1]]);
                    $rules->execute(['table' => $table, 'name' => $match[1]]);
                    if ($foreign->fetchAll(PDO::FETCH_NUM) !== $expected || $rules->fetch(PDO::FETCH_NUM) !== ['RESTRICT', 'RESTRICT']) {
                        throw new RuntimeException('T017 foreign key mismatch: ' . $table . '.' . $match[1]);
                    }
                }
                preg_match_all('/(?:^|\\n)\\s*(?:ADD\\s+)?(UNIQUE\\s+)?KEY\\s+(\\w+)\\s*\\(([^)]+)\\)/i', $statement, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $index->execute(['table' => $table, 'name' => $match[2]]);
                    $rows = $index->fetchAll(PDO::FETCH_NUM);
                    $expected = array_map(static fn (string $field): array => [$field, $match[1] === '' ? 1 : 0], self::names($match[3]));
                    foreach ($rows as &$row) {
                        $row[1] = (int) $row[1];
                    }
                    unset($row);
                    if ($rows !== $expected) {
                        throw new RuntimeException('T017 index mismatch: ' . $table . '.' . $match[2]);
                    }
                }
                preg_match_all('/CONSTRAINT\\s+(ck_\\w+)\\s+CHECK\\s*\\(/i', $statement, $matches);
                foreach ($matches[1] as $name) {
                    $check->execute(['table' => $table, 'name' => $name]);
                    if ($check->fetchColumn() !== 'YES') {
                        throw new RuntimeException('T017 check missing or unenforced: ' . $table . '.' . $name);
                    }
                }
            }
        }
        $fields = $pdo->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        foreach ($expectedColumns as $table => $expected) {
            $fields->execute(['table' => $table]);
            $actual = $fields->fetchAll(PDO::FETCH_COLUMN);
            sort($expected);
            sort($actual);
            if ($actual !== $expected) {
                throw new RuntimeException('T017 column inventory mismatch: ' . $table
                    . '; missing: ' . implode(', ', array_diff($expected, $actual))
                    . '; extra: ' . implode(', ', array_diff($actual, $expected)));
            }
        }
    }

    /** @return list<string> */
    private static function names(string $fields): array
    {
        return array_map(static fn (string $field): string => trim($field, " `\t\r\n"), explode(',', $fields));
    }
}
