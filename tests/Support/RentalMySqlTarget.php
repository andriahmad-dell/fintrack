<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class RentalMySqlTarget
{
    private const TABLES = [
        'accounts', 'balance_snapshots', 'bill_series', 'bills', 'budget_line_items',
        'income_records', 'income_sources', 'monthly_budgets', 'rental_charges',
        'rental_cost_allocations', 'rental_costs', 'rental_deposit_movements', 'rental_deposits',
        'rental_leases', 'rental_movements', 'rental_properties', 'rental_rent_payments',
        'rental_tenants', 'rental_vacancies', 'report_periods', 'salary_components', 'transactions', 'users',
    ];

    public static function connect(): PDO
    {
        if (
            getenv('FINTRACK_RENTAL_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_RENTAL_T012_APPROVED') !== '1'
            || getenv('FINTRACK_RENTAL_DB_HOST') !== '127.0.0.1'
            || getenv('FINTRACK_RENTAL_DB_PORT') !== '3306'
            || getenv('FINTRACK_RENTAL_DB_DATABASE') !== 'fintrack_t012_rentals_test'
            || getenv('FINTRACK_RENTAL_DB_USERNAME') !== 'fintrack_t012_test'
        ) {
            throw new RuntimeException('Rental integration requires the separately approved loopback T012 target.');
        }
        $password = getenv('FINTRACK_RENTAL_DB_PASSWORD');
        if (!is_string($password)) {
            throw new RuntimeException('The rental test password is not set.');
        }

        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t012_rentals_test;charset=utf8mb4',
            'fintrack_t012_test',
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $identity = $pdo->query(
            'SELECT DATABASE() AS selected_schema, CURRENT_USER() AS effective_account, '
            . 'CURRENT_ROLE() AS active_roles, @@port AS server_port'
        )->fetch();
        if (
            !is_array($identity)
            || $identity['selected_schema'] !== 'fintrack_t012_rentals_test'
            || $identity['effective_account'] !== 'fintrack_t012_test@localhost'
            || strtoupper((string) $identity['active_roles']) !== 'NONE'
            || (int) $identity['server_port'] !== 3306
        ) {
            throw new RuntimeException('The rental test connection identity is unsafe.');
        }

        $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $schemaGrant = false;
        foreach ($grants as $grant) {
            if (!is_string($grant) || stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('The rental test grants are unsafe.');
            }
            $grant = str_replace(['\\_', '\\%'], ['_', '%'], $grant);
            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', $grant) === 1) {
                continue;
            }
            if (preg_match('/\bGRANT\s+(.+?)\s+ON\s+`?fintrack_t012_rentals_test`?\.\*/i', $grant, $matches) !== 1) {
                throw new RuntimeException('The rental account has a grant outside the isolated schema.');
            }
            $privileges = array_map(static fn (string $privilege): string => strtoupper(trim($privilege)), explode(',', $matches[1]));
            sort($privileges);
            if ($privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE'] || $schemaGrant) {
                throw new RuntimeException('The rental account requires only schema-level DML grants.');
            }
            $schemaGrant = true;
        }
        if (!$schemaGrant) {
            throw new RuntimeException('The rental schema DML grant was not found.');
        }

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $expected = self::TABLES;
        sort($expected);
        if ($tables !== $expected) {
            $missing = array_values(array_diff($expected, $tables));
            $extra = array_values(array_diff($tables, $expected));
            throw new RuntimeException(sprintf(
                'The T012 schema inventory differs. Missing: %s. Extra: %s.',
                $missing === [] ? '(none)' : implode(', ', $missing),
                $extra === [] ? '(none)' : implode(', ', $extra)
            ));
        }
        $engines = $pdo->query(
            'SELECT ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\''
        )->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES) || array_filter($engines, static fn ($engine): bool => $engine !== 'InnoDB') !== []) {
            throw new RuntimeException('The rental test schema must contain only InnoDB tables.');
        }

        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The rental test schema is not empty.');
            }
        }
    }
}
