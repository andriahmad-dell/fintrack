<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Reports\ReportService;
use FinTrack\Domain\Rentals\RentalService;
use FinTrack\Domain\Finance\BillConflictException;
use FinTrack\Domain\Finance\BillService;
use FinTrack\Http\Controllers\RentalController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\BillRepository;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\RentalRepository;
use FinTrack\Persistence\ReportRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\RentalMySqlTarget;
use PDO;
use PHPUnit\Framework\TestCase;

final class RentalWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    private ?Database $database = null;
    /** @var list<array{id: string, email: string}> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_RENTAL_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_RENTAL_T012_APPROVED') !== '1') {
            self::markTestSkipped('Rental integration requires separate T012 approval and opt-in.');
        }
        $this->pdo = RentalMySqlTarget::connect();
        RentalMySqlTarget::assertEmpty($this->pdo);
        $this->database = new Database($this->pdo);
    }

    public function testOwnerIsolationInstallmentsAndGeneralReporting(): void
    {
        $database = $this->requireDatabase();
        $owner = $this->createOwner();
        $other = $this->createOwner();
        $database->execute(
            'INSERT INTO rental_properties (owner_id, property_type, name, occupancy_status) '
            . 'VALUES (:owner_id, :type, :name, :status)',
            ['owner_id' => $owner, 'type' => 'house', 'name' => 'Synthetic house', 'status' => 'occupied']
        );
        $property = $this->lastId();
        $database->execute(
            'INSERT INTO rental_tenants (owner_id, alias) VALUES (:owner_id, :alias)',
            ['owner_id' => $owner, 'alias' => 'Tenant A']
        );
        $tenant = $this->lastId();
        $database->execute(
            'INSERT INTO rental_leases '
            . '(owner_id, property_id, tenant_id, start_date, end_date, rent_amount, payment_frequency, status) '
            . 'VALUES (:owner_id, :property_id, :tenant_id, :start_date, :end_date, :amount, :frequency, :status)',
            [
                'owner_id' => $owner, 'property_id' => $property, 'tenant_id' => $tenant,
                'start_date' => '2026-03-01', 'end_date' => null, 'amount' => '1000',
                'frequency' => 'monthly', 'status' => 'active',
            ]
        );
        $lease = $this->lastId();
        $database->execute(
            'INSERT INTO rental_charges (owner_id, property_id, lease_id, due_date, amount_due, status) '
            . 'VALUES (:owner_id, :property_id, :lease_id, :due_date, :amount_due, :status)',
            [
                'owner_id' => $owner, 'property_id' => $property, 'lease_id' => $lease,
                'due_date' => '2026-03-01', 'amount_due' => '1000', 'status' => 'unpaid',
            ]
        );
        $charge = $this->lastId();
        $repository = new RentalRepository($database);
        $first = $repository->recordNewRentPayment($owner, $property, $charge, '600', '2026-03-31', null, true);
        $beforeDenial = $database->fetchOne(
            'SELECT paid_amount, paid_date, income_record_id, transaction_id FROM rental_charges '
            . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
            ['owner_id' => $owner, 'property_id' => $property, 'id' => $charge]
        );

        try {
            $repository->recordNewRentPayment($other, $property, $charge, '100', '2026-04-01', null, true);
            self::fail('A different owner must not be able to pay the charge.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame($beforeDenial, $database->fetchOne(
            'SELECT paid_amount, paid_date, income_record_id, transaction_id FROM rental_charges '
            . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
            ['owner_id' => $owner, 'property_id' => $property, 'id' => $charge]
        ));
        $second = $repository->recordNewRentPayment($owner, $property, $charge, '400', '2026-04-04', null, true);
        self::assertNotSame($first->transactionId, $second->transactionId);
        $summary = $database->fetchOne(
            'SELECT paid_amount, paid_date, income_record_id, transaction_id FROM rental_charges '
            . 'WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
            ['owner_id' => $owner, 'property_id' => $property, 'id' => $charge]
        );
        self::assertSame('1000', $summary['paid_amount']);
        self::assertSame('2026-04-04', $summary['paid_date']);
        self::assertNull($summary['income_record_id']);
        self::assertNull($summary['transaction_id']);
        foreach (['transactions', 'income_records', 'rental_movements', 'rental_rent_payments'] as $table) {
            $row = $database->fetchOne('SELECT COUNT(*) AS count FROM `' . $table . '` WHERE owner_id = :owner_id', ['owner_id' => $owner]);
            self::assertSame(2, (int) $row['count']);
        }

        $report = (new ReportService(new ReportRepository($database)))->buildReport($owner, [
            'period' => '2026-04',
            'income_basis' => 'received_date',
        ]);
        self::assertSame('400', $report['metrics']['income']['amount']);
        self::assertSame('400', $report['metrics']['net_cash_flow']['amount']);

        $apartment = $repository->createProperty($owner, 'apartment', 'Synthetic apartment', 'vacant', null);
        $vacancy = $repository->createVacancy($owner, $apartment->id, '2026-04-01', null);
        self::assertNull($vacancy->endDate);
        try {
            $repository->createLease($owner, $apartment->id, $tenant, '2026-04-01', null, '1000', 'monthly', 'Active', null);
            self::fail('Mixed-case active leases must not overlap a vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        try {
            $repository->createVacancy($owner, $property, '2026-03-31', '2026-04-01');
            self::fail('An active lease must prevent overlapping vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        try {
            $repository->createVacancy($other, $apartment->id, '2026-04-01', null);
            self::fail('A foreign property must not be changed.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        $repository->clearTenantAlias($owner, $tenant);
        $tenantRow = $database->fetchOne(
            'SELECT alias FROM rental_tenants WHERE owner_id = :owner_id AND id = :id',
            ['owner_id' => $owner, 'id' => $tenant]
        );
        self::assertNull($tenantRow['alias']);
        $leaseRow = $database->fetchOne(
            'SELECT tenant_id FROM rental_leases WHERE owner_id = :owner_id AND property_id = :property_id AND id = :id',
            ['owner_id' => $owner, 'property_id' => $property, 'id' => $lease]
        );
        self::assertSame($tenant, (string) $leaseRow['tenant_id']);
        $updatedLease = $repository->updateLease(
            $owner,
            $property,
            $lease,
            $tenant,
            '2026-03-01',
            '2027-02-28',
            '1000',
            'monthly',
            'Active',
            null
        );
        self::assertSame('2027-02-28', $updatedLease->endDate);
        try {
            $repository->createVacancy($owner, $property, '2026-05-01', null);
            self::fail('A mixed-case active lease must prevent vacancy.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->statusCode());
        }
        try {
            $repository->updateLease(
                $other,
                $property,
                $lease,
                $tenant,
                '2026-03-01',
                null,
                '1000',
                'monthly',
                'active',
                null
            );
            self::fail('A foreign lease must not be changed.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }

        $deposit = $repository->createDeposit($owner, $property, $lease, '1000', null);
        $transactionIds = [];
        foreach ([
            ['rental_deposit_receipt', '1000', '2026-03-31'],
            ['rental_deposit_refund', '400', '2026-04-05'],
        ] as [$type, $amount, $date]) {
            $database->execute(
                'INSERT INTO transactions (owner_id, transaction_type, status, amount, date, category, source_name) '
                . 'VALUES (:owner_id, :type, :status, :amount, :date, :category, :source_name)',
                [
                    'owner_id' => $owner, 'type' => $type, 'status' => 'posted', 'amount' => $amount,
                    'date' => $date, 'category' => 'Rental deposit', 'source_name' => 'Synthetic deposit',
                ]
            );
            $transactionIds[] = $this->lastId();
        }
        $receipt = $repository->recordLinkedDepositMovement(
            $owner,
            $property,
            $deposit->id,
            'receipt',
            '1000',
            '2026-03-31',
            $transactionIds[0]
        );
        $refund = $repository->recordLinkedDepositMovement(
            $owner,
            $property,
            $deposit->id,
            'refund',
            '400',
            '2026-04-05',
            $transactionIds[1]
        );
        self::assertSame($transactionIds[0], $receipt->transactionId);
        self::assertSame($transactionIds[1], $refund->transactionId);
        self::assertNotSame($receipt->transactionId, $refund->transactionId);
        $count = $database->fetchOne(
            'SELECT COUNT(*) AS count FROM transactions WHERE owner_id = :owner_id',
            ['owner_id' => $owner]
        );
        self::assertSame(4, (int) $count['count']);
        $depositRow = $database->fetchOne(
            'SELECT refunded_amount, transaction_id FROM rental_deposits WHERE owner_id = :owner_id AND id = :id',
            ['owner_id' => $owner, 'id' => $deposit->id]
        );
        self::assertSame('400', $depositRow['refunded_amount']);
        self::assertNull($depositRow['transaction_id']);

        $cost = $repository->createCost($owner, $property, 'Repairs', '1000', '2026-03-31', '2026-04-06', null, null, null, true, [
            ['property_id' => $property, 'amount' => '400'],
            ['property_id' => $apartment->id, 'amount' => '300'],
        ], null);
        $allocationRows = $database->fetchAll(
            'SELECT property_id, amount FROM rental_cost_allocations '
            . 'WHERE owner_id = :owner_id AND cost_id = :cost_id ORDER BY property_id',
            ['owner_id' => $owner, 'cost_id' => $cost->id]
        );
        self::assertCount(2, $allocationRows);
        self::assertSame('400', $allocationRows[0]['amount']);
        self::assertSame('300', $allocationRows[1]['amount']);

        $report = (new ReportService(new ReportRepository($database)))->buildReport($owner, [
            'period' => '2026-04',
            'income_basis' => 'received_date',
        ]);
        self::assertSame('400', $report['metrics']['income']['amount']);
        self::assertSame('1000', $report['metrics']['actual_spending']['amount']);
        self::assertSame('-1000', $report['metrics']['net_cash_flow']['amount']);

        $rentals = new RentalService($repository);
        $rentalReport = $rentals->report($owner, '2026-04-01', '2026-04-30');
        self::assertSame('400', $rentalReport['properties'][$property]['rent_received']);
        self::assertSame('400', $rentalReport['properties'][$property]['costs']);
        self::assertSame('300', $rentalReport['properties'][$apartment->id]['costs']);
        self::assertSame('700', $rentalReport['combined']['costs']);
        self::assertSame('-300', $rentalReport['combined']['net_cash_flow']);
        self::assertSame('600', $rentalReport['combined']['deposits_held']);
        try {
            $rentals->report($other, '2026-04-01', '2026-04-30', $property);
            self::fail('A foreign rental report must not be readable.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        self::assertSame($rentalReport, $rentals->report($owner, '2026-04-01', '2026-04-30'));

        $bills = new BillRepository($database);
        $bill = $bills->createOneTime($owner, [
            'name' => 'Synthetic repair', 'category' => 'Repairs', 'due_date' => '2026-04-07', 'notes' => null,
        ]);
        $linkedCost = $repository->createCost(
            $owner,
            $property,
            'Repairs',
            '800',
            '2026-04-07',
            null,
            null,
            $bill->id,
            null,
            false,
            [
                ['property_id' => $property, 'amount' => '600'],
                ['property_id' => $apartment->id, 'amount' => '100'],
            ],
            null
        );
        $settlement = [
            'actual_amount' => '650', 'paid_date' => '2026-04-08',
            'payment_account_id' => null, 'payment_method' => null, 'notes' => null,
        ];
        $beforeSettlement = $database->fetchOne(
            'SELECT COUNT(*) AS count FROM transactions WHERE owner_id = :owner_id',
            ['owner_id' => $owner]
        );
        try {
            $bills->settle($owner, $bill->id, $settlement);
            self::fail('A settlement below the rental allocations must fail.');
        } catch (BillConflictException $exception) {
            self::assertSame('actual_amount', $exception->field);
        }
        self::assertNotSame('paid', $bills->findByOwnerAndId($owner, $bill->id)->status);
        self::assertSame($beforeSettlement, $database->fetchOne(
            'SELECT COUNT(*) AS count FROM transactions WHERE owner_id = :owner_id',
            ['owner_id' => $owner]
        ));
        self::assertSame($rentalReport, $rentals->report($owner, '2026-04-01', '2026-04-30'));

        $settlement['actual_amount'] = '900';
        $settled = $bills->settle($owner, $bill->id, $settlement);
        $linked = $database->fetchOne(
            'SELECT amount, paid_date, transaction_id FROM rental_costs WHERE owner_id = :owner_id AND id = :id',
            ['owner_id' => $owner, 'id' => $linkedCost->id]
        );
        self::assertSame('2026-04-08', $linked['paid_date']);
        self::assertSame('900', $linked['amount']);
        self::assertSame($settled->transactionId, (string) $linked['transaction_id']);
        $afterSettlement = $rentals->report($owner, '2026-04-01', '2026-04-30');
        self::assertSame('1400', $afterSettlement['combined']['costs']);

        $router = new Router();
        (new RentalController($rentals, new AuthMiddleware(), new BillService($bills)))->registerRoutes($router);
        $token = str_repeat('a', 64);
        $context = [
            'session' => ['user_id' => $owner, 'csrf_token' => $token],
            'csrf_request_token' => $token,
            'body' => ['lease_id' => $lease, 'due_date' => '2026-05-01', 'amount_due' => '100'],
        ];
        $foreign = $context;
        $foreign['session']['user_id'] = $other;
        $beforeCharges = $database->fetchOne(
            'SELECT COUNT(*) AS count FROM rental_charges WHERE owner_id = :owner_id',
            ['owner_id' => $owner]
        );
        self::assertSame(404, $router->dispatch('POST', '/rentals/' . $property . '/charges', $foreign)->status());
        self::assertSame($beforeCharges, $database->fetchOne(
            'SELECT COUNT(*) AS count FROM rental_charges WHERE owner_id = :owner_id',
            ['owner_id' => $owner]
        ));
        $created = $router->dispatch('POST', '/rentals/' . $property . '/charges', $context);
        self::assertSame(201, $created->status());
        $newChargeId = json_decode($created->body(), true, flags: JSON_THROW_ON_ERROR)['record']['id'];
        $context['body'] = ['amount' => '50', 'received_date' => '2026-05-02', 'unallocated' => true];
        $payment = $router->dispatch('POST', '/rentals/' . $property . '/charges/' . $newChargeId . '/payments', $context);
        self::assertSame(201, $payment->status());
        self::assertStringContainsString('do not change an account balance', $payment->body());
        $foreign['query'] = ['start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'property_id' => $property];
        self::assertSame(404, $router->dispatch('GET', '/rentals/reports', $foreign)->status());
        $context['query'] = $foreign['query'];
        $may = $router->dispatch('GET', '/rentals/reports', $context);
        self::assertSame(200, $may->status());
        self::assertSame('50', json_decode($may->body(), true, flags: JSON_THROW_ON_ERROR)['combined']['rent_received']);
        $context['body'] = ['name' => 'Updated synthetic house', 'occupancy_status' => 'occupied'];
        $foreign['body'] = $context['body'];
        self::assertSame(404, $router->dispatch('PATCH', '/rentals/properties/' . $property, $foreign)->status());
        self::assertSame(200, $router->dispatch('PATCH', '/rentals/properties/' . $property, $context)->status());
        $propertyRow = $database->fetchOne(
            'SELECT name, property_type FROM rental_properties WHERE owner_id = :owner_id AND id = :id',
            ['owner_id' => $owner, 'id' => $property]
        );
        self::assertSame('Updated synthetic house', $propertyRow['name']);
        self::assertSame('house', $propertyRow['property_type']);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null && $this->pdo !== null) {
            foreach ($this->owners as $owner) {
                foreach ([
                    'report_periods', 'rental_cost_allocations', 'rental_costs', 'rental_deposit_movements',
                    'rental_rent_payments', 'rental_movements', 'rental_deposits', 'rental_charges',
                    'rental_vacancies', 'rental_leases', 'rental_tenants', 'rental_properties',
                    'income_records', 'bills', 'transactions',
                ] as $table) {
                    $this->database->execute('DELETE FROM `' . $table . '` WHERE owner_id = :owner_id', ['owner_id' => $owner['id']]);
                }
                $this->database->execute(
                    'DELETE FROM users WHERE id = :id AND email = :email',
                    ['id' => $owner['id'], 'email' => $owner['email']]
                );
            }
            RentalMySqlTarget::assertEmpty(RentalMySqlTarget::connect());
        }
        parent::tearDown();
    }

    private function createOwner(): string
    {
        $email = 'rental-' . bin2hex(random_bytes(12)) . '@example.test';
        $this->requireDatabase()->execute(
            'INSERT INTO users (email, status, created_at) VALUES (:email, :status, :created_at)',
            ['email' => $email, 'status' => 'active', 'created_at' => gmdate('Y-m-d H:i:s')]
        );
        $id = $this->lastId();
        $this->owners[] = ['id' => $id, 'email' => $email];

        return $id;
    }

    private function lastId(): string
    {
        self::assertNotNull($this->pdo);
        return $this->pdo->lastInsertId();
    }

    private function requireDatabase(): Database
    {
        self::assertNotNull($this->database);
        return $this->database;
    }
}
