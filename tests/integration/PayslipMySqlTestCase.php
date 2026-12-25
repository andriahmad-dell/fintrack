<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Persistence\Database;
use FinTrack\Tests\Support\PayslipMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class PayslipMySqlTestCase extends TestCase
{
    protected ?Database $database = null;
    protected ?PDO $pdo = null;

    /**
     * @var list<array{id: string, email: string}>
     */
    private array $createdOwners = [];

    /**
     * @var array{host: string, port: int, schema: string, username: string, password: string}|null
     */
    private ?array $configuration = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            getenv('FINTRACK_PAYSLIP_MYSQL_INTEGRATION') !== '1'
            || getenv('FINTRACK_PAYSLIP_T011_APPROVED') !== '1'
        ) {
            self::markTestSkipped('The separately approved t011 payslip MySQL workflow is disabled.');
        }

        $connection = PayslipMySqlTarget::connect();
        $this->pdo = $connection['pdo'];
        $this->configuration = $connection['configuration'];
        PayslipMySqlTarget::assertEmptySchema($this->pdo);
        $this->database = new Database($this->pdo);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null && $this->pdo !== null) {
            foreach ($this->createdOwners as $owner) {
                $parameters = ['owner_id' => $owner['id']];
                $this->database->execute('DELETE FROM payslip_reviews WHERE owner_id = :owner_id', $parameters);
                $this->database->execute('DELETE FROM salary_components WHERE owner_id = :owner_id', $parameters);
                $this->database->execute('DELETE FROM income_records WHERE owner_id = :owner_id', $parameters);
                $this->database->execute(
                    'DELETE FROM users WHERE id = :owner_id AND email = :email',
                    ['owner_id' => $owner['id'], 'email' => $owner['email']]
                );
            }

            $fresh = $this->freshConnection();

            foreach ($this->createdOwners as $owner) {
                foreach (['payslip_reviews', 'salary_components', 'income_records', 'users'] as $table) {
                    $column = $table === 'users' ? 'id' : 'owner_id';
                    $statement = $fresh->prepare('SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $column . '` = ?');
                    $statement->execute([$owner['id']]);

                    if ((int) $statement->fetchColumn() !== 0) {
                        throw new RuntimeException('A synthetic payslip MySQL fixture remained after cleanup.');
                    }
                }
            }
        }

        parent::tearDown();
    }

    protected function createOwner(string $label): string
    {
        $database = $this->requireDatabase();
        $token = bin2hex(random_bytes(12));
        $email = sprintf('payslip-%s-%s@example.test', $label, $token);
        $database->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created_at)',
            [
                'email' => $email,
                'status' => 'active',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]
        );
        $ownerId = $this->requirePdo()->lastInsertId();
        $this->createdOwners[] = ['id' => $ownerId, 'email' => $email];

        return $ownerId;
    }

    protected function requireDatabase(): Database
    {
        if ($this->database === null) {
            self::fail('The approved t011 test connection is unavailable.');
        }

        return $this->database;
    }

    protected function requirePdo(): PDO
    {
        if ($this->pdo === null) {
            self::fail('The approved t011 test connection is unavailable.');
        }

        return $this->pdo;
    }

    protected function freshConnection(): PDO
    {
        if ($this->configuration === null) {
            self::fail('The verified t011 configuration is unavailable.');
        }

        $configuration = $this->configuration;
        $pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $configuration['host'],
                $configuration['port'],
                $configuration['schema']
            ),
            $configuration['username'],
            $configuration['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        PayslipMySqlTarget::assertSafeConnection($pdo);

        return $pdo;
    }
}
