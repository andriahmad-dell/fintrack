<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\AccountConflictException;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\AccountValidationException;
use FinTrack\Domain\Finance\BalanceSnapshot;
use FinTrack\Domain\Finance\Transaction;
use FinTrack\Http\Controllers\AccountController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class AccountContractTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testAccountsPageRendersAccountsSnapshotsAndCashFlowSummary(): void
    {
        $service = $this->createMock(AccountService::class);
        $account = $this->account();
        $snapshot = new BalanceSnapshot('21', self::OWNER_ID, '10', '2098-01-31', '900000', '900000', '0', 'matched');
        $service->expects(self::once())
            ->method('buildOverview')
            ->with(self::OWNER_ID)
            ->willReturn([
                'accounts' => [['account' => $account, 'live_balance' => '900000']],
                'snapshots_by_account' => ['10' => [['snapshot' => $snapshot, 'anchor_date' => '2098-01-01', 'anchor_type' => 'opening_balance']]],
                'transactions' => [new Transaction('31', self::OWNER_ID, 'transfer', 'posted', '50000', '2098-01-10', 'Move', '10', '11')],
                'cash_flow' => [
                    'income_total' => '0',
                    'expense_total' => '0',
                    'transfer_total' => '50000',
                    'card_payment_total' => '0',
                    'net_cash_flow' => '0',
                ],
            ]);

        $response = $this->router($service)->dispatch('GET', '/accounts', $this->context([]));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Main Bank', $response->body());
        self::assertStringContainsString('****1234', $response->body());
        self::assertStringContainsString('A matching balance does not prove history is complete.', $response->body());
        self::assertStringContainsString('Transfer (not counted as expense)', $response->body());
    }

    public function testCreateUpdateSnapshotAndTransactionContracts(): void
    {
        $service = $this->createMock(AccountService::class);
        $service->expects(self::once())
            ->method('createAccount')
            ->with(self::OWNER_ID, [
                'name' => 'Main Bank',
                'account_type' => 'bank',
                'identifier_masked' => '****1234',
                'opening_balance' => '1000000',
                'opening_date' => '2098-01-01',
            ])
            ->willReturn($this->account());
        $service->expects(self::once())
            ->method('updateAccount')
            ->with(self::OWNER_ID, '10', ['status' => 'archived'])
            ->willReturn(new Account('10', self::OWNER_ID, 'Main Bank', 'BankCo', 'bank', '****1234', '1000000', '2098-01-01', 'archived'));
        $service->expects(self::once())
            ->method('createSnapshot')
            ->with(self::OWNER_ID, '10', ['snapshot_date' => '2098-01-31', 'reported_balance' => '950000'])
            ->willReturn(new BalanceSnapshot('21', self::OWNER_ID, '10', '2098-01-31', '950000', '900000', '50000', 'needs_review'));
        $service->expects(self::once())
            ->method('createTransaction')
            ->with(self::OWNER_ID, [
                'transaction_type' => 'transfer',
                'amount' => '50000',
                'date' => '2098-01-10',
                'category' => 'Move',
                'account_id' => '10',
                'counter_account_id' => '11',
            ])
            ->willReturn(new Transaction('31', self::OWNER_ID, 'transfer', 'posted', '50000', '2098-01-10', 'Move', '10', '11'));

        $router = $this->router($service);

        $created = $router->dispatch('POST', '/accounts', $this->context([
            'name' => 'Main Bank',
            'account_type' => 'bank',
            'identifier_masked' => '****1234',
            'opening_balance' => '1000000',
            'opening_date' => '2098-01-01',
        ]));
        self::assertSame(201, $created->status());

        $updated = $router->dispatch('PATCH', '/accounts/10', $this->context(['status' => 'archived']));
        self::assertSame(200, $updated->status());
        self::assertArrayNotHasKey('Location', $updated->headers());

        $snap = $router->dispatch('POST', '/accounts/10/snapshots', $this->context([
            'snapshot_date' => '2098-01-31',
            'reported_balance' => '950000',
        ]));
        self::assertSame(201, $snap->status());
        $snapBody = json_decode($snap->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('50000', $snapBody['snapshot']['difference']);
        self::assertSame('needs_review', $snapBody['snapshot']['review_status']);
        self::assertFalse($snapBody['snapshot']['complete_history_proven']);

        $tx = $router->dispatch('POST', '/transactions', $this->context([
            'transaction_type' => 'transfer',
            'amount' => '50000',
            'date' => '2098-01-10',
            'category' => 'Move',
            'account_id' => '10',
            'counter_account_id' => '11',
        ]));
        self::assertSame(201, $tx->status());
        $txBody = json_decode($tx->body(), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($txBody['transaction']['counts_as_income']);
        self::assertFalse($txBody['transaction']['counts_as_expense']);
    }

    public function testArchivedAccountRemainsVisibleButCannotBeChosenForNewMovements(): void
    {
        $service = $this->createMock(AccountService::class);
        $archived = new Account('11', self::OWNER_ID, 'Old Bank', null, 'bank', null, '500', '2098-01-01', 'archived');
        $service->method('buildOverview')->willReturn([
            'accounts' => [
                ['account' => $this->account(), 'live_balance' => '900000'],
                ['account' => $archived, 'live_balance' => '500'],
            ],
            'snapshots_by_account' => [],
            'transactions' => [],
            'cash_flow' => [
                'income_total' => '0', 'expense_total' => '0', 'transfer_total' => '0',
                'card_payment_total' => '0', 'net_cash_flow' => '0',
            ],
        ]);
        $response = $this->router($service)->dispatch('GET', '/accounts', $this->context([]));
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Old Bank', $response->body());
        self::assertStringContainsString('Rp 500', $response->body());
        foreach (['snapshot-account-id', 'transaction-account-id', 'transaction-counter-account-id'] as $id) {
            self::assertSame(1, preg_match('/<select[^>]*id="' . $id . '"[^>]*>(.*?)<\\/select>/s', $response->body(), $match));
            self::assertStringContainsString('value="10"', $match[1]);
            self::assertStringNotContainsString('value="11"', $match[1]);
        }
    }

    public function testErrorsAuthCsrfAndCrossOwnerResponses(): void
    {
        $service = $this->createMock(AccountService::class);
        $service->expects(self::once())
            ->method('createSnapshot')
            ->willThrowException(new AccountConflictException('snapshot_date'));
        $service->expects(self::once())
            ->method('updateAccount')
            ->willThrowException(new HttpException(404, 'The account was not found.'));
        $service->expects(self::once())
            ->method('createAccount')
            ->willThrowException(new AccountValidationException('identifier_masked', 'Provide only a non-identifying label or masked suffix.'));
        $router = $this->router($service);

        self::assertSame(409, $router->dispatch('POST', '/accounts/10/snapshots', $this->context([
            'snapshot_date' => '2098-01-31',
            'reported_balance' => '100',
        ]))->status());
        self::assertSame(404, $router->dispatch('PATCH', '/accounts/999', $this->context(['status' => 'archived']))->status());
        self::assertSame(422, $router->dispatch('POST', '/accounts', $this->context([
            'name' => 'Bank',
            'account_type' => 'bank',
            'identifier_masked' => 'bad',
            'opening_balance' => '0',
            'opening_date' => '2098-01-01',
        ]))->status());

        // CSRF and Auth gates
        self::assertSame(419, $router->dispatch('POST', '/accounts', ['body' => []])->status());
        self::assertSame(401, $router->dispatch('POST', '/transactions', [
            'session' => ['csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'body' => [],
        ])->status());
    }

    private function router(AccountService $service): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new AccountController($service))->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function context(array $body): array
    {
        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'csrf_token' => self::CSRF_TOKEN,
            'query' => [],
            'body' => $body + ['_csrf' => self::CSRF_TOKEN],
        ];
    }

    private function account(): Account
    {
        return new Account('10', self::OWNER_ID, 'Main Bank', 'BankCo', 'bank', '****1234', '1000000', '2098-01-01', 'active');
    }
}
