<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use PDO;
use RuntimeException;

final class PayslipMySqlTarget
{
    public const SCHEMA = 'fintrack_t011_payslip_test';

    private const EXPECTED_TABLES = [
        'accounts',
        'balance_snapshots',
        'bill_series',
        'bills',
        'budget_line_items',
        'income_records',
        'income_sources',
        'monthly_budgets',
        'payslip_reviews',
        'salary_components',
        'transactions',
        'users',
    ];

    /**
     * @return array{pdo: PDO, configuration: array{host: string, port: int, schema: string, username: string, password: string}}
     */
    public static function connect(): array
    {
        if (
            getenv('FINTRACK_PAYSLIP_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_PAYSLIP_T011_APPROVED') !== '1'
        ) {
            throw new RuntimeException('Payslip MySQL verification requires explicit t011 approval and opt-in.');
        }

        $host = self::requiredEnvironmentValue('FINTRACK_PAYSLIP_DB_HOST');
        $schema = self::requiredEnvironmentValue('FINTRACK_PAYSLIP_DB_DATABASE');
        $username = self::requiredEnvironmentValue('FINTRACK_PAYSLIP_DB_USERNAME');
        $password = self::requiredEnvironmentValue('FINTRACK_PAYSLIP_DB_PASSWORD', true);
        $portText = self::requiredEnvironmentValue('FINTRACK_PAYSLIP_DB_PORT');
        $port = filter_var($portText, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        if (
            $host !== '127.0.0.1'
            || $schema !== self::SCHEMA
            || $username !== 'fintrack_t011_test'
            || $port !== 3306
        ) {
            throw new RuntimeException('Payslip MySQL checks are restricted to the approved loopback t011 target.');
        }

        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $schema),
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        self::assertSafeConnection($pdo);
        self::assertExpectedSchema($pdo);

        return [
            'pdo' => $pdo,
            'configuration' => [
                'host' => $host,
                'port' => $port,
                'schema' => $schema,
                'username' => $username,
                'password' => $password,
            ],
        ];
    }

    public static function assertEmptySchema(PDO $pdo): void
    {
        foreach (self::EXPECTED_TABLES as $table) {
            $statement = $pdo->query('SELECT COUNT(*) FROM `' . $table . '`');

            if ($statement === false || (int) $statement->fetchColumn() !== 0) {
                throw new RuntimeException('The approved t011 schema is not empty; no fixture writes were made.');
            }
        }
    }

    public static function assertSafeConnection(PDO $pdo): void
    {
        $identity = $pdo->query(
            'SELECT DATABASE() AS selected_schema, CURRENT_USER() AS effective_account, '
            . 'CURRENT_ROLE() AS active_roles, VERSION() AS server_version'
        )?->fetch();

        if (
            !is_array($identity)
            || $identity['selected_schema'] !== self::SCHEMA
            || $identity['effective_account'] !== 'fintrack_t011_test@localhost'
            || strtoupper((string) $identity['active_roles']) !== 'NONE'
            || !str_starts_with((string) $identity['server_version'], '8.4.3')
        ) {
            throw new RuntimeException('Payslip MySQL connection identity, role, or server version is unsafe.');
        }

        $grants = $pdo->query('SHOW GRANTS')?->fetchAll(PDO::FETCH_COLUMN);

        if (!is_array($grants) || $grants === []) {
            throw new RuntimeException('Payslip MySQL grants could not be verified.');
        }

        foreach ($grants as $grant) {
            if (!is_string($grant) || stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('Payslip MySQL grants include an unsafe grant option.');
            }

            $normalizedGrant = str_replace(['\\_', '\\%'], ['_', '%'], $grant);

            if (preg_match('/\bGRANT\s+USAGE\s+ON\s+\*\.\*/i', $normalizedGrant) === 1) {
                continue;
            }

            $schemaPattern = preg_quote(self::SCHEMA, '/');

            if (
                preg_match(
                    '/\bGRANT\s+(.+?)\s+ON\s+`?' . $schemaPattern . '`?\.\*/i',
                    $normalizedGrant,
                    $grantParts
                ) !== 1
            ) {
                throw new RuntimeException('Payslip MySQL account has a privilege outside the isolated schema.');
            }

            $privileges = array_map(
                static fn (string $privilege): string => strtoupper(trim($privilege)),
                explode(',', $grantParts[1])
            );
            sort($privileges);

            if ($privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException(
                    'Payslip MySQL account must have only SELECT, INSERT, UPDATE, and DELETE on the isolated schema.'
                );
            }
        }
    }

    private static function assertExpectedSchema(PDO $pdo): void
    {
        $tables = $pdo->query('SHOW TABLES')?->fetchAll(PDO::FETCH_COLUMN);

        if (!is_array($tables)) {
            throw new RuntimeException('Payslip test schema tables could not be inspected.');
        }

        $tables = array_map('strval', $tables);
        sort($tables);
        $expected = self::EXPECTED_TABLES;
        sort($expected);

        if ($tables !== $expected) {
            throw new RuntimeException(
                'The approved t011 schema must contain the 001, 003, and 004 migrations; no DDL was applied.'
            );
        }

        $engines = $pdo->query(
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\''
        )?->fetchAll();

        if (!is_array($engines) || count($engines) !== count(self::EXPECTED_TABLES)) {
            throw new RuntimeException('Payslip test schema table engines could not be verified.');
        }

        foreach ($engines as $engine) {
            if (($engine['ENGINE'] ?? null) !== 'InnoDB') {
                throw new RuntimeException('Every payslip test table must use InnoDB.');
            }
        }

        $constraints = $pdo->query(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS '
            . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = \'payslip_reviews\''
        )?->fetchAll(PDO::FETCH_COLUMN);

        foreach ([
            'uq_payslip_reviews_owner_id',
            'uq_payslip_reviews_salary_record',
            'ck_payslip_reviews_approval_link',
            'ck_payslip_reviews_retention',
            'ck_payslip_reviews_payload_scrubbed',
            'fk_payslip_reviews_owner',
            'fk_payslip_reviews_salary',
        ] as $requiredConstraint) {
            if (!is_array($constraints) || !in_array($requiredConstraint, $constraints, true)) {
                throw new RuntimeException('The payslip migration is missing a required key or constraint.');
            }
        }
    }

    private static function requiredEnvironmentValue(string $name, bool $allowEmpty = false): string
    {
        $value = getenv($name);

        if ($value === false || (!$allowEmpty && trim($value) === '')) {
            throw new RuntimeException(sprintf('Required payslip MySQL setting %s is missing.', $name));
        }

        return $value;
    }
}
