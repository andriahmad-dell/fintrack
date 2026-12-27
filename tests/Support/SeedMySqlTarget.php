<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class SeedMySqlTarget
{
    public const TABLES = [
        'accounts','balance_snapshots','bill_series','bills','budget_line_items','contributions',
        'contribution_audit','consumption_records','goal_progress_entries','goal_progress_audit',
        'goals','income_records','income_sources','monthly_budgets','payslip_reviews','profile_photos',
        'record_change_audit','report_periods','rental_charges','rental_cost_allocations','rental_costs',
        'rental_deposit_movements','rental_deposits','rental_leases','rental_movements',
        'rental_properties','rental_rent_payments','rental_tenants','rental_vacancies','salary_components',
        'transactions','user_profiles','users','zakat_estimates','zakat_income_source_assignments','zakat_settings',
    ];

    public static function connect(): PDO
    {
        if (getenv('FINTRACK_SEED_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_SEED_T020_APPROVED') !== '1'
            || getenv('FINTRACK_SEED_DB_HOST') !== '127.0.0.1'
            || getenv('FINTRACK_SEED_DB_PORT') !== '3306'
            || getenv('FINTRACK_SEED_DB_DATABASE') !== 'fintrack_t020_seed_test'
            || getenv('FINTRACK_SEED_DB_USERNAME') !== 'fintrack_t020_test') {
            throw new RuntimeException('T020 seed integration is not explicitly configured.');
        }
        $password = getenv('FINTRACK_SEED_DB_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The T020 test credential is unavailable.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t020_seed_test;charset=utf8mb4',
            'fintrack_t020_test',
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]
        );
        $identity = $pdo->query('SELECT DATABASE(),CURRENT_USER(),CURRENT_ROLE(),@@port')->fetch(PDO::FETCH_NUM);
        if (!is_array($identity) || $identity[0] !== 'fintrack_t020_seed_test'
            || $identity[1] !== 'fintrack_t020_test@localhost'
            || strtoupper((string) $identity[2]) !== 'NONE' || (int) $identity[3] !== 3306) {
            throw new RuntimeException('The T020 connection identity is unsafe.');
        }
        $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $found = false;
        foreach ($grants as $grant) {
            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', (string) $grant) === 1) {
                continue;
            }
            if (stripos((string) $grant, 'WITH GRANT OPTION') !== false
                || preg_match('/\bGRANT\s+(.+?)\s+ON\s+`?fintrack_t020_seed_test`?\.\*/i', (string) $grant, $matches) !== 1) {
                throw new RuntimeException('The T020 account has an unsafe grant.');
            }
            $privileges = array_map('trim', explode(',', $matches[1]));
            sort($privileges);
            if ($found || $privileges !== ['DELETE','INSERT','SELECT','UPDATE']) {
                throw new RuntimeException('T020 requires exactly schema-scoped DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The T020 DML grant was not found.');
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $expected = self::TABLES;
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException('T020 table inventory mismatch.');
        }
        $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        if (array_filter($engines, static fn ($engine): bool => $engine !== 'InnoDB') !== []) {
            throw new RuntimeException('T020 tables must be InnoDB.');
        }
        return $pdo;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('T020 baseline is not empty: ' . $table);
            }
        }
    }
}
