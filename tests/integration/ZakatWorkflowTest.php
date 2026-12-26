<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\RecordCorrectionService;
use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Zakat\ZakatValidationException;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Persistence\ContributionRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Persistence\ZakatRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\ZakatMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class ZakatWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_ZAKAT_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_ZAKAT_T017_APPROVED') !== '1') {
            self::markTestSkipped('Zakat integration requires separate T017 approval and opt-in.');
        }
        $this->pdo = ZakatMySqlTarget::connect();
        ZakatMySqlTarget::assertEmpty($this->pdo);
    }

    public function testEstimatePersistenceHistoryAndRentalSourceIsolation(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'zakat-owner@example.test');
        $other = $this->owner($database, 'zakat-other@example.test');
        $salarySource = $this->incomeSource($database, $owner, 'Salary');
        $otherSource = $this->incomeSource($database, $owner, 'Other');
        $foreignSource = $this->incomeSource($database, $other, 'Foreign');
        $salary = $this->income($database, $owner, 'salary', '6000000', '2026-05', '2026-06-01');
        $salarySecond = $this->income($database, $owner, 'salary', '4000000', '2026-05', '2026-06-02');
        [$rental, $property] = $this->rentalIncome($database, $owner);
        $this->income($database, $owner, 'other', '1000000', '2026-05', '2026-05-03', null, $otherSource);
        $foreign = $this->income($database, $other, 'salary', '999', '2026-05', '2026-05-01', null, $foreignSource);
        $contributions = new ContributionService(new ContributionRepository($database));
        $contributions->create($owner, ['category' => 'zakat', 'amount' => '25000', 'date' => '2026-05-04', 'unallocated' => true]);
        $service = new ZakatWorkflowService(new ZakatRepository($database), $contributions);
        $unassigned = $service->sources($owner, '2026-05', 'earning_period');
        self::assertFalse($unassigned[0]['selectable']);
        try {
            $service->assignSource($owner, ['income_id' => $salary, 'source_id' => $foreignSource]);
            self::fail('A foreign source must not be assigned.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
        foreach ([$foreign, $rental] as $blockedIncome) {
            try {
                $service->assignSource($owner, ['income_id' => $blockedIncome, 'source_id' => $salarySource]);
                self::fail('Foreign and rental income must not receive estimate-only assignments.');
            } catch (HttpException $exception) {
                self::assertSame(422, $exception->statusCode());
            }
        }
        $service->assignSource($owner, ['income_id' => $salary, 'source_id' => $salarySource]);
        $service->assignSource($owner, ['income_id' => $salarySecond, 'source_id' => $salarySource]);
        self::assertNull($database->fetchOne(
            'SELECT source_id FROM income_records WHERE owner_id = :owner AND id = :id',
            ['owner' => $owner, 'id' => $salary]
        )['source_id']);
        $settings = [
            'salary_rate' => '3', 'rental_rate' => '5', 'custom_rate' => '1',
            'basis' => 'received_date', 'threshold' => '0', 'deduction' => '0',
        ];
        self::assertSame($settings, $service->saveSettings($owner, $settings));
        self::assertSame($settings, $service->settings($owner));
        self::assertSame('2.5', $service->settings($other)['salary_rate']);
        $earning = $service->sources($owner, '2026-05', 'earning_period');
        self::assertCount(3, $earning);
        self::assertSame(['salary', 'rental', 'other'], array_column($earning, 'kind'));
        self::assertSame('10000000', $earning[0]['amount']);
        self::assertSame([$salary, $salarySecond], array_column($earning[0]['records'], 'id'));
        self::assertSame([$rental], array_column($earning[1]['records'], 'id'));
        self::assertSame(
            ['rental:' . $property, 'source:' . $otherSource],
            array_column($service->sources($owner, '2026-05', 'received_date'), 'id')
        );
        $transactionCount = (int) $database->fetchOne('SELECT COUNT(*) AS n FROM transactions WHERE owner_id = :owner', ['owner' => $owner])['n'];
        $selection = [
            ['id' => 'source:' . $salarySource, 'rate' => '2.5', 'threshold' => '7000000', 'deduction' => '0'],
            ['id' => 'rental:' . $property, 'rate' => '5', 'threshold' => '0', 'deduction' => '0'],
        ];
        $first = $service->generate($owner, ['period' => '2026-05', 'basis' => 'earning_period', 'sources' => $selection], '2026-05-10');
        self::assertSame('350000', $first['estimate']['result']);
        self::assertSame('25000', $first['estimate']['prior_payments_applied']['paid']);
        self::assertSame('325000', $first['reconciliation']['remaining']);
        self::assertStringContainsString('not a religious ruling', $first['disclosure']);
        self::assertSame($transactionCount, (int) $database->fetchOne('SELECT COUNT(*) AS n FROM transactions WHERE owner_id = :owner', ['owner' => $owner])['n']);
        $second = $service->generate($owner, [
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:' . $salarySource, 'rate' => '3', 'threshold' => '0', 'deduction' => '0']],
        ], '2026-05-10');
        self::assertSame('300000', $second['estimate']['result']);
        $history = $service->history($owner, '2026-05');
        self::assertCount(2, $history);
        self::assertSame(['current', 'superseded'], array_map(static fn ($estimate): string => $estimate->status, $history));
        self::assertSame('350000', $history[1]->result);
        self::assertSame('2.5', $history[1]->sourceBreakdown[0]['rate']);
        self::assertSame('3', $history[0]->sourceBreakdown[0]['rate']);
        self::assertSame('25000', $history[1]->priorPaymentsApplied['paid']);
        self::assertSame($transactionCount, (int) $database->fetchOne('SELECT COUNT(*) AS n FROM transactions WHERE owner_id = :owner', ['owner' => $owner])['n']);
        self::assertSame('275000', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['remaining']);
        self::assertNull($service->summary($other, '2026-05', '2026-05-10'));
        try {
            $service->generate($owner, [
                'period' => '2026-05', 'basis' => 'earning_period',
                'sources' => [['id' => 'source:' . $foreignSource, 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
            ], '2026-05-10');
            self::fail('A foreign source must not be used.');
        } catch (ZakatValidationException $exception) {
            self::assertSame('sources', $exception->field);
        }
        self::assertCount(2, $service->history($owner, '2026-05'));
    }

    public function testContributionChangesReconcileCurrentEstimateAndReports(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'zakat-changes@example.test');
        $other = $this->owner($database, 'zakat-foreign@example.test');
        $salarySource = $this->incomeSource($database, $owner, 'Salary');
        $this->income($database, $owner, 'salary', '10000', '2026-05', '2026-05-01', null, $salarySource);
        $repository = new ContributionRepository($database);
        $contributions = new ContributionService($repository);
        $corrections = new RecordCorrectionService($repository);
        $service = new ZakatWorkflowService(new ZakatRepository($database), $contributions);
        $reports = new ReportService(new ReportRepository($database));
        $service->generate($owner, [
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:' . $salarySource, 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
        ], '2026-05-10');
        $record = $contributions->create($owner, ['category' => 'zakat', 'amount' => '100', 'date' => '2026-05-01', 'unallocated' => true]);
        $contributions->create($owner, ['category' => 'infaq', 'amount' => '40', 'date' => '2026-05-02', 'unallocated' => true]);
        $contributions->create($owner, ['category' => 'zakat', 'amount' => '70', 'date' => '2026-05-11', 'unallocated' => true]);
        $contributions->create($owner, ['category' => 'zakat', 'amount' => '60', 'date' => '2026-04-30', 'unallocated' => true]);
        $contributions->create($other, ['category' => 'zakat', 'amount' => '50', 'date' => '2026-05-01', 'unallocated' => true]);
        self::assertSame('100', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['paid']);
        self::assertSame('150', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['remaining']);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('210', $report['metrics']['contributions']['amount']);
        self::assertSame('210', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-210', $report['metrics']['net_cash_flow']['amount']);
        $corrections->correct($owner, $record->id, ['category' => 'zakat', 'amount' => '150', 'date' => '2026-05-01']);
        self::assertSame('150', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['paid']);
        self::assertSame('100', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['remaining']);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('260', $report['metrics']['contributions']['amount']);
        self::assertSame('260', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-260', $report['metrics']['net_cash_flow']['amount']);
        $corrections->delete($owner, $record->id);
        self::assertSame('0', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['paid']);
        self::assertSame('250', $service->summary($owner, '2026-05', '2026-05-10')['reconciliation']['remaining']);
        $report = $reports->buildReport($owner, ['period' => '2026-05']);
        self::assertSame('110', $report['metrics']['contributions']['amount']);
        self::assertSame('110', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-110', $report['metrics']['net_cash_flow']['amount']);
        self::assertNull($service->summary($other, '2026-05', '2026-05-10'));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pdo !== null) {
                $database = new Database($this->pdo);
                foreach ($this->owners as $owner) {
                    foreach ([
                        'zakat_estimates', 'zakat_income_source_assignments', 'zakat_settings', 'report_periods', 'contribution_audit', 'contributions',
                        'rental_movements', 'income_records', 'income_sources', 'rental_properties', 'transactions',
                    ] as $table) {
                        $database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner', ['owner' => $owner]);
                    }
                    $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
                }
            }
        } finally {
            $this->pdo = null;
            if (getenv('FINTRACK_ZAKAT_MYSQL_INTEGRATION') === '1' && getenv('FINTRACK_ZAKAT_T017_APPROVED') === '1') {
                ZakatMySqlTarget::assertEmpty(ZakatMySqlTarget::connect());
            }
            parent::tearDown();
        }
    }

    private function owner(Database $database, string $email): string
    {
        $database->execute(
            "INSERT INTO users (email, status, created_at) VALUES (:email, 'active', '2026-01-01 00:00:00')",
            ['email' => $email]
        );
        $id = (string) $this->pdo->lastInsertId();
        $this->owners[] = $id;
        return $id;
    }

    private function incomeSource(Database $database, string $owner, string $name): string
    {
        $database->execute(
            "INSERT INTO income_sources (owner_id, name, status) VALUES (:owner, :name, 'active')",
            ['owner' => $owner, 'name' => $name]
        );
        return (string) $this->pdo->lastInsertId();
    }

    private function income(Database $database, string $owner, string $kind, string $amount, string $period, string $received, ?string $transaction = null, ?string $source = null): string
    {
        $database->execute(
            'INSERT INTO income_records (owner_id, income_type, amount, earning_period, received_date, source_name, transaction_id, source_id) '
            . 'VALUES (:owner, :kind, :amount, :period, :received, :label, :transaction, :source)',
            ['owner' => $owner, 'kind' => $kind, 'amount' => $amount, 'period' => $period, 'received' => $received, 'label' => 'Synthetic', 'transaction' => $transaction, 'source' => $source]
        );
        return (string) $this->pdo->lastInsertId();
    }

    /** @return array{string, string} */
    private function rentalIncome(Database $database, string $owner): array
    {
        $database->execute(
            "INSERT INTO rental_properties (owner_id, property_type, name, occupancy_status) VALUES (:owner, 'house', 'Synthetic house', 'occupied')",
            ['owner' => $owner]
        );
        $property = (string) $this->pdo->lastInsertId();
        $database->execute(
            "INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category) VALUES (:owner, 'income', 'posted', '2000000', '2026-05-02', 'Rent')",
            ['owner' => $owner]
        );
        $transaction = (string) $this->pdo->lastInsertId();
        $income = $this->income($database, $owner, 'other', '2000000', '2026-05', '2026-05-02', $transaction);
        $database->execute(
            "INSERT INTO rental_movements (owner_id, property_id, kind, amount, movement_date, income_record_id, transaction_id) "
            . "VALUES (:owner, :property, 'rent', '2000000', '2026-05-02', :income, :transaction)",
            ['owner' => $owner, 'property' => $property, 'income' => $income, 'transaction' => $transaction]
        );
        return [$income, $property];
    }
}
