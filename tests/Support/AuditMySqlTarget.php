<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class AuditMySqlTarget
{
    private const TABLES = [
        'accounts', 'balance_snapshots', 'bill_series', 'bills', 'budget_line_items',
        'contribution_audit', 'contributions', 'goal_progress_entries', 'goals', 'income_records',
        'income_sources', 'monthly_budgets', 'rental_charges',
        'rental_cost_allocations', 'rental_costs', 'rental_deposit_movements', 'rental_deposits',
        'rental_leases', 'rental_movements', 'rental_properties', 'rental_rent_payments',
        'rental_tenants', 'rental_vacancies', 'salary_components', 'transactions', 'users',
    ];

    public static function connect(): PDO
    {
        if (getenv('FINTRACK_AUDIT_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_AUDIT_T015_APPROVED') !== '1'
            || getenv('FINTRACK_AUDIT_DB_HOST') !== '127.0.0.1'
            || getenv('FINTRACK_AUDIT_DB_PORT') !== '3306'
            || getenv('FINTRACK_AUDIT_DB_DATABASE') !== 'fintrack_t015_audit_test'
            || getenv('FINTRACK_AUDIT_DB_USERNAME') !== 'fintrack_t015_test') {
            throw new RuntimeException('Audit integration requires the separately approved loopback T015 target.');
        }
        $password = getenv('FINTRACK_AUDIT_DB_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The audit test password is not set.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t015_audit_test;charset=utf8mb4',
            'fintrack_t015_test',
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $identity = $pdo->query('SELECT DATABASE() AS selected_schema, CURRENT_USER() AS effective_account, CURRENT_ROLE() AS active_roles, @@port AS server_port')->fetch();
        if (!is_array($identity) || $identity['selected_schema'] !== 'fintrack_t015_audit_test'
            || $identity['effective_account'] !== 'fintrack_t015_test@localhost'
            || strtoupper((string) $identity['active_roles']) !== 'NONE' || (int) $identity['server_port'] !== 3306) {
            throw new RuntimeException('The audit test connection identity is unsafe.');
        }
        $found = false;
        foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (!is_string($grant) || stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('The audit test grants are unsafe.');
            }
            $grant = str_replace(['\\_', '\\%'], ['_', '%'], $grant);
            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) === 1) {
                continue;
            }
            if (preg_match('/\bGRANT\s+(.+?)\s+ON\s+`?fintrack_t015_audit_test`?\.\*/i', $grant, $matches) !== 1) {
                throw new RuntimeException('The audit account has a grant outside the isolated schema.');
            }
            $privileges = array_map(static fn (string $value): string => strtoupper(trim($value)), explode(',', $matches[1]));
            sort($privileges);
            if ($found || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException('The audit account requires only schema-level DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The audit schema DML grant was not found.');
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $expected = self::TABLES;
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException('The T015 schema inventory differs from the proposed guarded inventory.');
        }
        $engines = $pdo->query(
            "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES) || array_filter($engines, static fn ($engine): bool => $engine !== 'InnoDB') !== []) {
            throw new RuntimeException('The audit test schema must contain only InnoDB tables.');
        }
        self::assertAuditSchema($pdo);
        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The audit test schema is not empty.');
            }
        }
    }

    private static function assertAuditSchema(PDO $pdo): void
    {
        $definitions = [
            'contribution_audit' => [
                ['id', 'bigint unsigned', 'NO', 'auto_increment'], ['owner_id', 'bigint unsigned', 'NO', ''],
                ['contribution_id', 'bigint unsigned', 'NO', ''], ['action', "enum('corrected','deleted')", 'NO', ''],
                ['before_financial', 'json', 'NO', ''], ['after_financial', 'json', 'YES', ''], ['created_at', 'datetime', 'NO', ''],
            ],
        ];
        $statement = $pdo->prepare(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table ORDER BY ORDINAL_POSITION'
        );
        foreach ($definitions as $table => $expected) {
            $statement->execute(['table' => $table]);
            if ($statement->fetchAll(PDO::FETCH_NUM) !== $expected) {
                throw new RuntimeException('The audit columns differ for ' . $table . '.');
            }
        }
        foreach ([
            ['contribution_audit', 'ix_contribution_audit_owner_record', ['owner_id', 'contribution_id', 'id'], 'fk_contribution_audit_owner'],
        ] as [$table, $index, $columns, $foreignKey]) {
            $statement = $pdo->prepare(
                'SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() '
                . 'AND TABLE_NAME = :table AND INDEX_NAME = :index ORDER BY SEQ_IN_INDEX'
            );
            $statement->execute(['table' => $table, 'index' => $index]);
            if ($statement->fetchAll(PDO::FETCH_COLUMN) !== $columns) {
                throw new RuntimeException('The audit index differs for ' . $table . '.');
            }
            $statement = $pdo->prepare(
                'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE '
                . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :constraint ORDER BY ORDINAL_POSITION'
            );
            $statement->execute(['table' => $table, 'constraint' => $foreignKey]);
            if ($statement->fetchAll(PDO::FETCH_NUM) !== [['owner_id', 'users', 'id']]) {
                throw new RuntimeException('The audit owner foreign key differs for ' . $table . '.');
            }
            $statement = $pdo->prepare(
                'SELECT UPDATE_RULE, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS '
                . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :constraint'
            );
            $statement->execute(['table' => $table, 'constraint' => $foreignKey]);
            if ($statement->fetch(PDO::FETCH_NUM) !== ['RESTRICT', 'RESTRICT']) {
                throw new RuntimeException('The audit owner foreign key actions differ for ' . $table . '.');
            }
        }
    }
}
