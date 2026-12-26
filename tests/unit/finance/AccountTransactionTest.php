<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\Transaction;
use FinTrack\Persistence\AccountRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AccountTransactionTest extends TestCase
{
    public function testAccountTypesOpeningBalanceAndStatusConstraints(): void
    {
        foreach (['bank', 'cash', 'card', 'digital_wallet'] as $type) {
            $account = new Account(
                id: '10',
                ownerId: '42',
                name: 'Synthetic ' . $type,
                provider: 'Provider',
                accountType: $type,
                identifierMasked: '****1234',
                openingBalance: '-500000',
                openingDate: '2098-01-01',
                status: 'active',
                seedAccountKey: 'acct-' . $type
            );
            self::assertSame($type, $account->accountType);
            self::assertSame('-500000', $account->openingBalance);
        }

        foreach ([
            ['accountType' => 'crypto'],
            ['status' => 'deleted'],
            ['openingDate' => '2098-02-30'],
            ['name' => '   '],
            ['openingBalance' => '12.50'],
        ] as $override) {
            $args = array_replace([
                'id' => '10',
                'ownerId' => '42',
                'name' => 'Main',
                'provider' => null,
                'accountType' => 'bank',
                'identifierMasked' => null,
                'openingBalance' => '1000',
                'openingDate' => '2098-01-01',
                'status' => 'active',
                'seedAccountKey' => null,
            ], $override);

            try {
                new Account(...$args);
                self::fail('Invalid account data was accepted: ' . json_encode($override));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testTransactionClassificationAndTransferCardPaymentRules(): void
    {
        $income = new Transaction('1', '42', 'income', 'posted', '1000000', '2098-01-10', 'Salary', '10');
        $expense = new Transaction('2', '42', 'expense', 'posted', '250000', '2098-01-11', 'Groceries', '10');
        $transfer = new Transaction('3', '42', 'transfer', 'posted', '300000', '2098-01-12', 'Savings', '10', '11');
        $cardPayment = new Transaction('4', '42', 'card_payment', 'posted', '150000', '2098-01-13', 'Card payoff', '10', '12');
        $voidExpense = new Transaction('5', '42', 'expense', 'void', '999999', '2098-01-14', 'Cancelled', '10');

        self::assertTrue($income->countsAsIncome());
        self::assertFalse($income->countsAsExpense());
        self::assertFalse($expense->countsAsIncome());
        self::assertTrue($expense->countsAsExpense());
        self::assertFalse($transfer->countsAsIncome());
        self::assertFalse($transfer->countsAsExpense());
        self::assertFalse($cardPayment->countsAsIncome());
        self::assertFalse($cardPayment->countsAsExpense());
        self::assertFalse($voidExpense->countsAsExpense());

        // Exact signed per-account impacts
        self::assertSame('1000000', (string) $income->signedEffectForAccount('10'));
        self::assertSame('-250000', (string) $expense->signedEffectForAccount('10'));
        self::assertSame('-300000', (string) $transfer->signedEffectForAccount('10'));
        self::assertSame('300000', (string) $transfer->signedEffectForAccount('11'));
        self::assertSame('-150000', (string) $cardPayment->signedEffectForAccount('10'));
        self::assertSame('150000', (string) $cardPayment->signedEffectForAccount('12'));
        self::assertSame('0', (string) $voidExpense->signedEffectForAccount('10'));

        $service = new AccountService($this->createMock(AccountRepository::class));
        self::assertSame([
            'income_total' => '1000000',
            'expense_total' => '250000',
            'transfer_total' => '300000',
            'card_payment_total' => '150000',
            'net_cash_flow' => '750000',
        ], $service->summarizeCashFlow([$income, $expense, $transfer, $cardPayment, $voidExpense]));
    }

    public function testTransactionRejectsInvalidAmountsAndEndpoints(): void
    {
        foreach ([
            ['amount' => '0'],
            ['amount' => '-100'],
            ['transactionType' => 'transfer', 'accountId' => '10', 'counterAccountId' => null],
            ['transactionType' => 'transfer', 'accountId' => '10', 'counterAccountId' => '10'],
            ['transactionType' => 'card_payment', 'accountId' => '10', 'counterAccountId' => '10'],
            ['transactionType' => 'expense', 'accountId' => '10', 'counterAccountId' => '11'],
            ['transactionType' => 'income', 'accountId' => '10', 'counterAccountId' => '11'],
            ['status' => 'pending'],
        ] as $override) {
            $args = array_replace([
                'id' => '1',
                'ownerId' => '42',
                'transactionType' => 'expense',
                'status' => 'posted',
                'amount' => '500',
                'date' => '2098-01-10',
                'category' => 'Household',
                'accountId' => '10',
                'counterAccountId' => null,
            ], $override);

            try {
                new Transaction(...$args);
                self::fail('Invalid transaction was accepted: ' . json_encode($override));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }

        }
    }

    public function testDepositLiabilitiesAffectBalanceAndNetCashFlowButNotIncomeOrSpending(): void
    {
        $receipt = new Transaction('1', '42', 'rental_deposit_receipt', 'posted', '1000', '2026-03-01', 'Deposit', '10');
        $refund = new Transaction('2', '42', 'rental_deposit_refund', 'posted', '400', '2026-04-01', 'Deposit refund', '10');
        $void = new Transaction('3', '42', 'rental_deposit_receipt', 'void', '500', '2026-04-02', 'Void', '10');

        self::assertFalse($receipt->countsAsIncome());
        self::assertFalse($refund->countsAsExpense());
        self::assertSame('1000', (string) $receipt->signedEffectForAccount('10'));
        self::assertSame('-400', (string) $refund->signedEffectForAccount('10'));
        self::assertSame('0', (string) $void->signedEffectForAccount('10'));
        $summary = (new AccountService($this->createMock(AccountRepository::class)))
            ->summarizeCashFlow([$receipt, $refund, $void]);
        self::assertSame('0', $summary['income_total']);
        self::assertSame('0', $summary['expense_total']);
        self::assertSame('600', $summary['net_cash_flow']);
    }

    public function testArchivedAccountsRemainInHistoricalBalancesAndTransfers(): void
    {
        $archived = new Account('10', '42', 'Old', null, 'bank', null, '1000', '2026-01-01', 'archived');
        $active = new Account('11', '42', 'Current', null, 'bank', null, '500', '2026-01-01', 'active');
        $transfer = new Transaction('1', '42', 'transfer', 'posted', '200', '2026-02-01', 'Move', '10', '11');
        $repository = $this->createMock(AccountRepository::class);
        $repository->method('findAllAccounts')->with('42')->willReturn([$archived, $active]);
        $repository->method('findTransactionsByOwner')->with('42')->willReturn([$transfer]);
        $repository->method('findSnapshotsByOwner')->with('42')->willReturn([]);
        $overview = (new AccountService($repository))->buildOverview('42');
        self::assertSame(['800', '700'], array_column($overview['accounts'], 'live_balance'));
        self::assertSame('200', $overview['cash_flow']['transfer_total']);
        self::assertSame('0', $overview['cash_flow']['net_cash_flow']);
    }
}
