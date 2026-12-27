<?php

declare(strict_types=1);

namespace FinTrack\Tests\Support;

use DirectoryIterator;
use PDO;
use RuntimeException;

final class ProfileMySqlTarget
{
    public const STORAGE = 'C:\Users\USER\.copilot\session-state\931e138e-a22c-4f8d-983f-7214bb50f41a\files\t018-profile-storage';

    private const TABLES = [
        'accounts', 'balance_snapshots', 'budget_line_items', 'income_records', 'income_sources',
        'monthly_budgets', 'profile_photos', 'salary_components', 'transactions', 'user_profiles', 'users',
    ];

    public static function connect(): PDO
    {
        foreach ([
            'FINTRACK_PROFILE_MYSQL_INTEGRATION' => '1',
            'FINTRACK_PROFILE_T018_APPROVED' => '1',
            'FINTRACK_PROFILE_T018_HOST' => '127.0.0.1',
            'FINTRACK_PROFILE_T018_PORT' => '3306',
            'FINTRACK_PROFILE_T018_DATABASE' => 'fintrack_t018_profile_test',
            'FINTRACK_PROFILE_T018_USERNAME' => 'fintrack_t018_test',
            'FINTRACK_PROFILE_T018_STORAGE' => self::STORAGE,
            'FINTRACK_PROFILE_T018_ACL_VERIFIED' => '1',
        ] as $name => $expected) {
            if (getenv($name) !== $expected) {
                throw new RuntimeException('The isolated T018 target is not explicitly configured and approved.');
            }
        }
        $password = getenv('FINTRACK_PROFILE_T018_PASSWORD');
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('The T018 test password is unavailable.');
        }
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=fintrack_t018_profile_test;charset=utf8mb4',
            'fintrack_t018_test',
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]
        );
        $identity = $pdo->query('SELECT DATABASE(), CURRENT_USER(), CURRENT_ROLE(), @@port')->fetch(PDO::FETCH_NUM);
        if (!is_array($identity) || array_slice($identity, 0, 3) !== ['fintrack_t018_profile_test', 'fintrack_t018_test@localhost', 'NONE']
            || (int) $identity[3] !== 3306) {
            throw new RuntimeException('The T018 connection identity is unsafe.');
        }
        self::assertGrants($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $expected = self::TABLES;
        sort($tables);
        sort($expected);
        if ($tables !== $expected) {
            throw new RuntimeException('T018 table inventory mismatch.');
        }
        $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== count(self::TABLES) || array_filter($engines, static fn ($value): bool => $value !== 'InnoDB') !== []) {
            throw new RuntimeException('All T018 tables must be InnoDB base tables.');
        }
        self::assertSchema($pdo);
        self::assertStorage();
        return $pdo;
    }

    /** @param list<string> $grants */
    public static function assertGrants(array $grants): void
    {
        $found = false;
        foreach ($grants as $grant) {
            if (preg_match("/\\AGRANT USAGE ON \\*\\.\\* TO [`']fintrack_t018_test[`']@[`']localhost[`']\\z/i", $grant) === 1) {
                continue;
            }
            $schema = preg_quote('fintrack\\_t018\\_profile\\_test', '/');
            if (preg_match("/\\AGRANT ([A-Z, ]+) ON `{$schema}`\\.\\* TO [`']fintrack_t018_test[`']@[`']localhost[`']\\z/i", $grant, $matches) !== 1) {
                throw new RuntimeException('The T018 account has an unsafe grant.');
            }
            $privileges = array_map(static fn (string $value): string => strtoupper(trim($value)), explode(',', $matches[1]));
            sort($privileges);
            if ($found || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
                throw new RuntimeException('T018 requires exactly schema-scoped DML grants.');
            }
            $found = true;
        }
        if (!$found) {
            throw new RuntimeException('The T018 DML grant was not found.');
        }
    }

    public static function assertEmpty(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) {
                throw new RuntimeException('The T018 baseline is not empty: ' . $table);
            }
        }
        self::assertStorage();
        foreach (new DirectoryIterator(self::STORAGE) as $entry) {
            if (!$entry->isDot()) {
                throw new RuntimeException('The T018 private storage baseline is not empty.');
            }
        }
    }

    public static function assertStorage(): void
    {
        $real = realpath(self::STORAGE);
        if ($real === false || is_link(self::STORAGE) || strcasecmp($real, self::STORAGE) !== 0 || !is_dir($real)) {
            throw new RuntimeException('The T018 private storage target is unsafe or missing.');
        }
    }

    private static function assertSchema(PDO $pdo): void
    {
        $columns = [
            'users.id' => ['bigint unsigned', 'NO'], 'users.email' => ['varchar(254)', 'NO'],
            'users.status' => ["enum('active','disabled')", 'NO'], 'users.created_at' => ['datetime', 'NO'],
            'user_profiles.id' => ['bigint unsigned', 'NO'], 'user_profiles.owner_id' => ['bigint unsigned', 'NO'],
            'user_profiles.display_name' => ['varchar(120)', 'NO'], 'user_profiles.photo_reference' => ['bigint unsigned', 'YES'],
            'user_profiles.photo_status' => ["enum('none','active')", 'NO'], 'user_profiles.password_hash' => ['varchar(255)', 'YES'],
            'user_profiles.password_updated_at' => ['datetime', 'YES'], 'user_profiles.session_version' => ['bigint unsigned', 'NO'],
            'profile_photos.id' => ['bigint unsigned', 'NO'], 'profile_photos.owner_id' => ['bigint unsigned', 'NO'],
            'profile_photos.storage_key' => ['char(64)', 'NO'], 'profile_photos.mime_type' => ["enum('image/jpeg','image/png','image/webp')", 'NO'],
            'profile_photos.size_bytes' => ['int unsigned', 'NO'], 'profile_photos.checksum' => ['char(64)', 'NO'],
            'profile_photos.status' => ["enum('active','removed')", 'NO'],
        ];
        $query = $pdo->prepare('SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :field');
        foreach ($columns as $name => $expected) {
            [$table, $field] = explode('.', $name);
            $query->execute(['table' => $table, 'field' => $field]);
            if ($query->fetch(PDO::FETCH_NUM) !== $expected) {
                throw new RuntimeException('T018 column mismatch: ' . $name);
            }
        }
        $inventory = [
            'users' => ['id', 'email', 'status', 'created_at'],
            'user_profiles' => ['id', 'owner_id', 'display_name', 'photo_reference', 'photo_status', 'password_hash', 'password_updated_at', 'session_version'],
            'profile_photos' => ['id', 'owner_id', 'storage_key', 'mime_type', 'size_bytes', 'checksum', 'status'],
        ];
        $query = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
        foreach ($inventory as $table => $expected) {
            $query->execute(['table' => $table]);
            $actual = $query->fetchAll(PDO::FETCH_COLUMN);
            sort($actual);
            sort($expected);
            if ($actual !== $expected) {
                throw new RuntimeException('T018 column inventory mismatch: ' . $table);
            }
        }
        $indexes = [
            'user_profiles.PRIMARY' => ['id'], 'user_profiles.uq_user_profiles_owner' => ['owner_id'],
            'profile_photos.PRIMARY' => ['id'], 'profile_photos.uq_profile_photos_owner_id' => ['owner_id', 'id'],
            'profile_photos.uq_profile_photos_storage_key' => ['storage_key'],
        ];
        $query = $pdo->prepare('SELECT COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :name ORDER BY SEQ_IN_INDEX');
        foreach ($indexes as $name => $fields) {
            [$table, $index] = explode('.', $name);
            $query->execute(['table' => $table, 'name' => $index]);
            $actual = $query->fetchAll(PDO::FETCH_NUM);
            foreach ($actual as &$row) {
                $row[1] = (int) $row[1];
            }
            unset($row);
            if ($actual !== array_map(static fn (string $field): array => [$field, 0], $fields)) {
                throw new RuntimeException('T018 index mismatch: ' . $name);
            }
        }
        $foreign = [
            'profile_photos.fk_profile_photos_owner' => [['owner_id', 'users', 'id']],
            'user_profiles.fk_user_profiles_owner' => [['owner_id', 'users', 'id']],
            'user_profiles.fk_user_profiles_photo' => [['owner_id', 'profile_photos', 'owner_id'], ['photo_reference', 'profile_photos', 'id']],
        ];
        $query = $pdo->prepare('SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :name ORDER BY ORDINAL_POSITION');
        $rules = $pdo->prepare('SELECT UPDATE_RULE, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :name');
        foreach ($foreign as $name => $expected) {
            [$table, $constraint] = explode('.', $name);
            $query->execute(['table' => $table, 'name' => $constraint]);
            $rules->execute(['table' => $table, 'name' => $constraint]);
            if ($query->fetchAll(PDO::FETCH_NUM) !== $expected || $rules->fetch(PDO::FETCH_NUM) !== ['RESTRICT', 'RESTRICT']) {
                throw new RuntimeException('T018 foreign key mismatch: ' . $name);
            }
        }
        $check = $pdo->prepare("SELECT t.ENFORCED, c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t "
            . "JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME "
            . "WHERE t.CONSTRAINT_SCHEMA = DATABASE() AND t.TABLE_NAME = :table AND t.CONSTRAINT_NAME = :name AND t.CONSTRAINT_TYPE = 'CHECK'");
        foreach ([
            'profile_photos' => ['ck_profile_photos_size', 'size_bytesbetween1and5242880'],
            'user_profiles' => ['ck_user_profiles_photo', "photo_status='none'andphoto_referenceisnullorphoto_status='active'andphoto_referenceisnotnull"],
        ] as $table => [$name, $expected]) {
            $check->execute(['table' => $table, 'name' => $name]);
            $actual = $check->fetch(PDO::FETCH_NUM);
            $expression = is_array($actual) ? strtolower((string) $actual[1]) : '';
            $expression = str_replace("\\'", "'", $expression);
            $expression = str_replace(['`', ' ', '(', ')', '_utf8mb4', '_ascii'], '', $expression);
            if (!is_array($actual) || $actual[0] !== 'YES' || $expression !== $expected) {
                throw new RuntimeException('T018 enforced check mismatch: ' . $name);
            }
            $clause = str_replace("\\'", "'", (string) $actual[1]);
            $samples = $table === 'profile_photos'
                ? '(SELECT 0 AS size_bytes UNION ALL SELECT 1 UNION ALL SELECT 5242880 UNION ALL SELECT 5242881)'
                : "(SELECT CAST('none' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_0900_ai_ci AS photo_status, "
                    . 'CAST(NULL AS UNSIGNED) AS photo_reference UNION ALL '
                    . "SELECT CAST('none' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_0900_ai_ci, 1 "
                    . "UNION ALL SELECT CAST('active' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_0900_ai_ci, NULL "
                    . "UNION ALL SELECT CAST('active' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_0900_ai_ci, 1)";
            $results = $pdo->query('SELECT CASE WHEN ' . $clause . ' THEN 1 ELSE 0 END FROM ' . $samples . ' AS samples')->fetchAll(PDO::FETCH_COLUMN);
            if (array_map('intval', $results) !== [0, 1, 1, 0] && $table === 'profile_photos') {
                throw new RuntimeException('T018 size check behavior differs.');
            }
            if (array_map('intval', $results) !== [1, 0, 0, 1] && $table === 'user_profiles') {
                throw new RuntimeException('T018 profile photo check behavior differs.');
            }
        }
    }
}
