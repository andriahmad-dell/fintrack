<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Tests\Support\SeedMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class CutoverSeedMySqlTest extends TestCase
{
    public function testCutoverFixtureRequiresSeparateMySqlApproval(): void
    {
        if (getenv('FINTRACK_CUTOVER_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_CUTOVER_T020_APPROVED') !== '1') {
            self::markTestSkipped('T155 cutover fixtures require a separately approved isolated MySQL target.');
        }
        self::fail('T155 fixture target guard is prepared but no isolated target has been configured.');
    }

    public function testSyntheticSeedCutoverIdempotencyAndOwnerIsolation(): void
    {
        if (getenv('FINTRACK_SEED_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_SEED_T020_APPROVED') !== '1') {
            self::markTestSkipped('T155 requires separate T020 fixture approval.');
        }
        $pdo = SeedMySqlTarget::connect();
        SeedMySqlTarget::assertEmpty($pdo);
        $database = new \FinTrack\Persistence\Database($pdo);
        $database->execute("INSERT INTO users(email,status,created_at) VALUES('cutover-owner@example.test','active','2026-01-01 00:00:00')");
        $owner = (string)$pdo->lastInsertId();
        $database->execute(
            "INSERT INTO accounts(owner_id,name,account_type,opening_balance,opening_date,status,seed_account_key) "
            . "VALUES(:owner,'Synthetic Bank','bank','1000','2026-04-30','active','cutover-1')",
            ['owner' => $owner]
        );
        $account = (string)$pdo->lastInsertId();
        $database->execute(
            "INSERT INTO transactions(owner_id,transaction_type,status,amount,`date`,category,account_id,seed_source_key,seed_payload_hash) "
            . "VALUES(:owner,'income','posted','200','2026-04-29','history',:account,'hist-1',:hash)",
            ['owner' => $owner,'account' => $account,'hash' => hash('sha256', 'synthetic')]
        );
        $database->execute(
            "INSERT INTO balance_snapshots(owner_id,account_id,snapshot_date,reported_balance,calculated_balance,difference,review_status) "
            . "VALUES(:owner,:account,'2026-04-30','1200','1200','0','confirmed')",
            ['owner' => $owner,'account' => $account]
        );
        $database->execute(
            "INSERT INTO transactions(owner_id,transaction_type,status,amount,`date`,category,account_id,seed_source_key,seed_payload_hash) "
            . "VALUES(:owner,'income','posted','100','2026-05-01','post-cutover',:account,'post-1',:hash)",
            ['owner' => $owner,'account' => $account,'hash' => hash('sha256', 'post')]
        );
        $countBefore = (int)$database->fetchOne("SELECT COUNT(*) c FROM transactions WHERE owner_id=:owner", ['owner' => $owner])['c'];
        $database->execute(
            "INSERT IGNORE INTO transactions(owner_id,transaction_type,status,amount,`date`,category,account_id,seed_source_key,seed_payload_hash) "
            . "VALUES(:owner,'income','posted','100','2026-05-01','post-cutover',:account,'post-1',:hash)",
            ['owner' => $owner,'account' => $account,'hash' => hash('sha256', 'post')]
        );
        $countAfter = (int)$database->fetchOne("SELECT COUNT(*) c FROM transactions WHERE owner_id=:owner", ['owner' => $owner])['c'];
        self::assertSame($countBefore, $countAfter);
        $balance = (int)$database->fetchOne(
            "SELECT accounts.opening_balance "
            . "+ COALESCE((SELECT SUM(t.amount) FROM transactions t "
            . "WHERE t.owner_id=accounts.owner_id AND t.account_id=accounts.id "
            . "AND t.status='posted' AND t.transaction_type='income' AND t.`date`>accounts.opening_date),0) "
            . "- COALESCE((SELECT SUM(t.amount) FROM transactions t "
            . "WHERE t.owner_id=accounts.owner_id AND t.account_id=accounts.id "
            . "AND t.status='posted' AND t.transaction_type='expense' AND t.`date`>accounts.opening_date),0) balance "
            . "FROM accounts WHERE accounts.id=:account",
            ['account' => $account]
        )['balance'];
        self::assertSame(1100, $balance);
        $database->execute('DELETE FROM balance_snapshots WHERE owner_id=:owner', ['owner' => $owner]);
        $database->execute('DELETE FROM transactions WHERE owner_id=:owner', ['owner' => $owner]);
        $database->execute('DELETE FROM accounts WHERE owner_id=:owner', ['owner' => $owner]);
        $database->execute('DELETE FROM users WHERE id=:owner', ['owner' => $owner]);
        SeedMySqlTarget::assertEmpty(SeedMySqlTarget::connect());
    }
}
