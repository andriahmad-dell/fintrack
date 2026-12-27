<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ReportService;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Tests\Support\SeedMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class SyntheticSeedDashboardTest extends TestCase
{
    public function testSyntheticSeedFixtureIsSyntheticOnlyAndPrepared(): void
    {
        $root = dirname(__DIR__, 2);
        $seed = file_get_contents($root . '/tests/fixtures/seeds/synthetic_seed.sql');
        self::assertIsString($seed);
        self::assertStringContainsString('seed-owner@example.test', $seed);
        self::assertStringContainsString('seed-other@example.test', $seed);
        self::assertStringNotContainsString('password', strtolower($seed));
    }

    public function testSyntheticSeedDashboardOwnerIsolationAndPositiveControl(): void
    {
        if (getenv('FINTRACK_SEED_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_SEED_T020_APPROVED') !== '1') {
            self::markTestSkipped('T154 requires separate T020 fixture approval.');
        }
        $pdo = SeedMySqlTarget::connect();
        SeedMySqlTarget::assertEmpty($pdo);
        $database = new Database($pdo);
        $owner = $this->owner($database, $pdo, 'seed-owner@example.test');
        $other = $this->owner($database, $pdo, 'seed-other@example.test');
        $database->execute(
            "INSERT INTO accounts (owner_id,name,account_type,opening_balance,opening_date,status,seed_account_key) "
            . "VALUES (:owner,'Synthetic Cash','cash','1000','2026-01-01','active','t154-cash')",
            ['owner' => $owner]
        );
        $account = (string) $pdo->lastInsertId();
        $database->execute(
            "INSERT INTO transactions (owner_id,transaction_type,status,amount,`date`,category,account_id) "
            . "VALUES (:owner,'income','posted','500','2026-04-10','salary',:account)",
            ['owner' => $owner,'account' => $account]
        );
        $database->execute(
            "INSERT INTO income_records (owner_id,income_type,amount,earning_period,received_date,source_name,transaction_id) "
            . "VALUES (:owner,'salary','500','2026-04','2026-04-10','Synthetic Salary',LAST_INSERT_ID())",
            ['owner' => $owner]
        );
        $report = (new ReportService(new ReportRepository($database)))->buildReport($owner, ['period' => '2026-04']);
        self::assertSame('500', $report['metrics']['income']['amount']);
        $foreign = $database->fetchOne('SELECT id FROM accounts WHERE owner_id=:owner', ['owner' => $other]);
        self::assertNull($foreign);
        $denied = $database->execute(
            'UPDATE accounts SET name=:name WHERE owner_id=:owner AND id=:id',
            ['name' => 'Denied','owner' => $other,'id' => $account]
        );
        self::assertSame(0, $denied->rowCount());
        $rows = $database->fetchAll('SELECT id FROM transactions WHERE owner_id=:owner', ['owner' => $owner]);
        self::assertCount(1, $rows);
        $this->cleanup($database, [$owner,$other]);
        SeedMySqlTarget::assertEmpty(SeedMySqlTarget::connect());
    }

    private function owner(Database $database, PDO $pdo, string $email): string
    {
        $database->execute(
            "INSERT INTO users(email,status,created_at) VALUES(:email,'active','2026-01-01 00:00:00')",
            ['email' => $email]
        );
        return (string) $pdo->lastInsertId();
    }

    /** @param list<string> $owners */
    private function cleanup(Database $database, array $owners): void
    {
        foreach (array_reverse($owners) as $owner) {
            $database->execute('DELETE FROM report_periods WHERE owner_id=:owner', ['owner' => $owner]);
            $database->execute('DELETE FROM income_records WHERE owner_id=:owner', ['owner' => $owner]);
            $database->execute('DELETE FROM transactions WHERE owner_id=:owner', ['owner' => $owner]);
            $database->execute('DELETE FROM accounts WHERE owner_id=:owner', ['owner' => $owner]);
            $database->execute('DELETE FROM users WHERE id=:owner', ['owner' => $owner]);
        }
    }
}
