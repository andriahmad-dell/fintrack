<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\AccountRepository;
use InvalidArgumentException;

class AccountService
{
    /**
     * Prohibited field names representing credentials or full account identifiers.
     * Values submitted under these keys are never echoed or stored.
     */
    private const PROHIBITED_KEYS = [
        'password',
        'passwd',
        'passcode',
        'pin',
        'cvv',
        'cvc',
        'pan',
        'card_number',
        'account_number',
        'wallet_number',
        'full_identifier',
        'iban',
        'iban_number',
        'routing_number',
        'login',
        'otp',
        'secret',
        'token',
        'credential',
        'credentials',
        'auth_code',
    ];

    public function __construct(private readonly AccountRepository $repository)
    {
    }

    /**
     * @return list<Account>
     */
    public function findAllAccounts(string $ownerId): array
    {
        $this->assertId($ownerId, 'owner_id');

        return $this->repository->findAllAccounts($ownerId);
    }

    /**
     * @return list<Transaction>
     */
    public function findTransactions(string $ownerId, ?string $accountId = null): array
    {
        $this->assertId($ownerId, 'owner_id');

        if ($accountId !== null) {
            $this->assertId($accountId, 'account_id');
        }

        return $this->repository->findTransactionsByOwner($ownerId, $accountId);
    }

    /**
     * @return list<BalanceSnapshot>
     */
    public function findSnapshots(string $ownerId, ?string $accountId = null): array
    {
        $this->assertId($ownerId, 'owner_id');

        if ($accountId !== null) {
            $this->assertId($accountId, 'account_id');
        }

        return $this->repository->findSnapshotsByOwner($ownerId, $accountId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createAccount(string $ownerId, array $input): Account
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertNoProhibitedFields($input);
        $this->assertAllowedKeys($input, [
            'name',
            'provider',
            'account_type',
            'identifier_masked',
            'opening_balance',
            'opening_date',
            'seed_account_key',
        ]);

        $accountType = $input['account_type'] ?? null;

        if (!is_string($accountType) || !in_array($accountType, Account::VALID_TYPES, true)) {
            throw new AccountValidationException('account_type', 'Select bank, cash, card, or digital wallet.');
        }

        $values = [
            'name' => $this->requiredText($input, 'name', 120, 'Enter an account name (up to 120 characters).'),
            'provider' => $this->optionalText($input, 'provider', 120),
            'account_type' => $accountType,
            'identifier_masked' => $this->optionalMaskedIdentifier($input),
            'opening_balance' => $this->requiredSignedAmount($input, 'opening_balance'),
            'opening_date' => $this->requiredDate($input, 'opening_date'),
            'status' => 'active',
            'seed_account_key' => $this->optionalSeedKey($input, 'seed_account_key', 100),
        ];

        return $this->repository->createAccount($ownerId, $values);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateAccount(string $ownerId, string $accountId, array $input): Account
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($accountId, 'id');
        $this->assertNoProhibitedFields($input);
        $this->assertAllowedKeys($input, [
            'name',
            'provider',
            'account_type',
            'identifier_masked',
            'status',
        ]);

        if ($input === []) {
            throw new AccountValidationException('request', 'Provide at least one field to update.');
        }

        $updates = [];

        if (array_key_exists('name', $input)) {
            $updates['name'] = $this->requiredText($input, 'name', 120, 'Enter an account name (up to 120 characters).');
        }

        if (array_key_exists('provider', $input)) {
            $updates['provider'] = $this->optionalText($input, 'provider', 120);
        }

        if (array_key_exists('account_type', $input)) {
            $accountType = $input['account_type'];

            if (!is_string($accountType) || !in_array($accountType, Account::VALID_TYPES, true)) {
                throw new AccountValidationException('account_type', 'Select bank, cash, card, or digital wallet.');
            }

            $updates['account_type'] = $accountType;
        }

        if (array_key_exists('identifier_masked', $input)) {
            $updates['identifier_masked'] = $this->optionalMaskedIdentifier($input);
        }

        if (array_key_exists('status', $input)) {
            $status = $input['status'];

            if (!is_string($status) || !in_array($status, Account::VALID_STATUSES, true)) {
                throw new AccountValidationException('status', 'Select active or archived.');
            }

            $updates['status'] = $status;
        }

        return $this->repository->updateAccount($ownerId, $accountId, $updates);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createTransaction(string $ownerId, array $input): Transaction
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertNoProhibitedFields($input);
        $this->assertAllowedKeys($input, [
            'transaction_type',
            'status',
            'amount',
            'date',
            'category',
            'account_id',
            'counter_account_id',
            'budget_line_item_id',
            'source_name',
            'notes',
        ]);

        $type = $input['transaction_type'] ?? null;

        if (!is_string($type) || !in_array($type, ['income', 'expense', 'transfer', 'card_payment'], true)) {
            throw new AccountValidationException('transaction_type', 'Select income, expense, transfer, or card payment.');
        }

        $status = $input['status'] ?? 'posted';

        if (!is_string($status) || !in_array($status, Transaction::VALID_STATUSES, true)) {
            throw new AccountValidationException('status', 'Select posted or void.');
        }

        $amount = $this->requiredPositiveAmount($input, 'amount');
        $accountId = $this->optionalId($input, 'account_id');
        $counterAccountId = $this->optionalId($input, 'counter_account_id');

        if (in_array($type, ['transfer', 'card_payment'], true)) {
            if ($accountId === null) {
                throw new AccountValidationException('account_id', 'Select the source account for this movement.');
            }

            if ($counterAccountId === null) {
                throw new AccountValidationException('counter_account_id', 'Select the destination account for this movement.');
            }

            if ($accountId === $counterAccountId) {
                throw new AccountValidationException('counter_account_id', 'Source and destination accounts must be different.');
            }
        } elseif ($counterAccountId !== null) {
            throw new AccountValidationException('counter_account_id', 'Only transfers and card payments use a counter account.');
        }

        return $this->repository->createTransaction($ownerId, [
            'transaction_type' => $type,
            'status' => $status,
            'amount' => $amount,
            'date' => $this->requiredDate($input, 'date'),
            'category' => $this->requiredText($input, 'category', 100, 'Enter a category (up to 100 characters).'),
            'account_id' => $accountId,
            'counter_account_id' => $counterAccountId,
            'budget_line_item_id' => $this->optionalId($input, 'budget_line_item_id'),
            'source_name' => $this->optionalText($input, 'source_name', 200),
            'notes' => $this->optionalUnboundedText($input, 'notes'),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createSnapshot(string $ownerId, string $accountId, array $input): BalanceSnapshot
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($accountId, 'account_id');
        $this->assertNoProhibitedFields($input);
        $this->assertAllowedKeys($input, ['snapshot_date', 'reported_balance']);

        $snapshotDate = $this->requiredDate($input, 'snapshot_date');
        $reportedBalance = $this->requiredSignedAmount($input, 'reported_balance');

        return $this->repository->createSnapshot(
            $ownerId,
            $accountId,
            $snapshotDate,
            $reportedBalance,
            function (Account $account, array $transactions, array $existingSnapshots) use ($snapshotDate, $reportedBalance): array {
                $anchor = $this->calculateSnapshotBalance($account, $snapshotDate, $transactions, $existingSnapshots);
                $calculated = $anchor === null ? null : $anchor['calculated_balance'];

                return BalanceSnapshot::reconcile($reportedBalance, $calculated);
            }
        );
    }

    /**
     * Shared live balance calculation anchored at Account.opening_balance / opening_date.
     * Applies only posted transactions dated strictly after opening_date.
     *
     * @param list<Transaction> $transactions
     */
    public function calculateLiveBalance(Account $account, array $transactions): string
    {
        $balance = Money::fromIdr($account->openingBalance);

        foreach ($transactions as $transaction) {
            if ($transaction->ownerId !== $account->ownerId || $transaction->status !== 'posted') {
                continue;
            }

            if ($transaction->date <= $account->openingDate) {
                continue;
            }

            $balance = $balance->add($transaction->signedEffectForAccount($account->id));
        }

        return (string) $balance;
    }

    /**
     * Calculates the expected balance for snapshotDate strictly from a prior
     * confirmed anchor:
     *   - A BalanceSnapshot explicitly marked review_status === 'confirmed'
     *     with snapshot_date < targetDate, OR
     *   - Account.opening_balance / opening_date (ONLY when targetDate > opening_date).
     *
     * Merely reported, unreviewed, needs_review, underdetermined, or matched
     * snapshots are NEVER used as confirmed anchors.
     * Date boundaries: excludes transactions dated <= anchor_date, includes
     * posted transactions dated <= snapshotDate, and excludes void transactions.
     *
     * @param list<Transaction> $transactions
     * @param list<BalanceSnapshot> $priorSnapshots
     * @return array{
     *     calculated_balance: string,
     *     anchor_date: string,
     *     anchor_type: string,
     *     anchor_balance: string
     * }|null
     */
    public function calculateSnapshotBalance(
        Account $account,
        string $snapshotDate,
        array $transactions,
        array $priorSnapshots
    ): ?array {
        $anchorDate = null;
        $anchorBalance = null;
        $anchorType = null;

        if ($snapshotDate > $account->openingDate) {
            $anchorDate = $account->openingDate;
            $anchorBalance = $account->openingBalance;
            $anchorType = 'opening_balance';
        }

        foreach ($priorSnapshots as $snapshot) {
            if (
                $snapshot->ownerId !== $account->ownerId
                || $snapshot->accountId !== $account->id
                || !$snapshot->isConfirmedAnchor()
                || $snapshot->snapshotDate >= $snapshotDate
            ) {
                continue;
            }

            if ($anchorDate === null || $snapshot->snapshotDate >= $anchorDate) {
                $anchorDate = $snapshot->snapshotDate;
                $anchorBalance = $snapshot->reportedBalance;
                $anchorType = 'confirmed_snapshot';
            }
        }

        if ($anchorDate === null || $anchorBalance === null || $anchorType === null) {
            return null;
        }

        $balance = Money::fromIdr($anchorBalance);

        foreach ($transactions as $transaction) {
            if ($transaction->ownerId !== $account->ownerId || $transaction->status !== 'posted') {
                continue;
            }

            if ($transaction->date <= $anchorDate || $transaction->date > $snapshotDate) {
                continue;
            }

            $balance = $balance->add($transaction->signedEffectForAccount($account->id));
        }

        return [
            'calculated_balance' => (string) $balance,
            'anchor_date' => $anchorDate,
            'anchor_type' => $anchorType,
            'anchor_balance' => $anchorBalance,
        ];
    }

    /**
     * Exact cash-flow classification summary. Transfers, card payments, and void
     * transactions are excluded from income, expense, and net cash flow so they
     * are never double counted.
     *
     * @param list<Transaction> $transactions
     * @return array{
     *     income_total: string,
     *     expense_total: string,
     *     transfer_total: string,
     *     card_payment_total: string,
     *     net_cash_flow: string
     * }
     */
    public function summarizeCashFlow(array $transactions): array
    {
        $income = Money::fromIdr('0');
        $expense = Money::fromIdr('0');
        $transfer = Money::fromIdr('0');
        $cardPayment = Money::fromIdr('0');
        $depositReceipts = Money::fromIdr('0');
        $depositRefunds = Money::fromIdr('0');

        foreach ($transactions as $transaction) {
            if ($transaction->status !== 'posted') {
                continue;
            }

            $amount = Money::fromIdr($transaction->amount);

            match ($transaction->transactionType) {
                'income' => $income = $income->add($amount),
                'expense' => $expense = $expense->add($amount),
                'transfer' => $transfer = $transfer->add($amount),
                'card_payment' => $cardPayment = $cardPayment->add($amount),
                'rental_deposit_receipt' => $depositReceipts = $depositReceipts->add($amount),
                'rental_deposit_refund' => $depositRefunds = $depositRefunds->add($amount),
            };
        }

        return [
            'income_total' => (string) $income,
            'expense_total' => (string) $expense,
            'transfer_total' => (string) $transfer,
            'card_payment_total' => (string) $cardPayment,
            'net_cash_flow' => (string) $income->subtract($expense)->add($depositReceipts)->subtract($depositRefunds),
        ];
    }

    /**
     * @return array{
     *     accounts: list<array<string, mixed>>,
     *     snapshots_by_account: array<string, list<array<string, mixed>>>,
     *     transactions: list<Transaction>,
     *     cash_flow: array{
     *         income_total: string,
     *         expense_total: string,
     *         transfer_total: string,
     *         card_payment_total: string,
     *         net_cash_flow: string
     *     }
     * }
     */
    public function buildOverview(string $ownerId): array
    {
        $this->assertId($ownerId, 'owner_id');
        $accounts = $this->repository->findAllAccounts($ownerId);
        $transactions = $this->repository->findTransactionsByOwner($ownerId);
        $snapshots = $this->repository->findSnapshotsByOwner($ownerId);

        $accountViews = [];
        $snapshotsByAccount = [];

        foreach ($accounts as $account) {
            $accountSnapshots = array_values(array_filter(
                $snapshots,
                static fn (BalanceSnapshot $s): bool => $s->accountId === $account->id
            ));
            $accountViews[] = [
                'account' => $account,
                'live_balance' => $this->calculateLiveBalance($account, $transactions),
            ];
            $snapshotsByAccount[$account->id] = array_map(
                function (BalanceSnapshot $snapshot) use ($account, $transactions, $accountSnapshots): array {
                    $anchor = $this->calculateSnapshotBalance(
                        $account,
                        $snapshot->snapshotDate,
                        $transactions,
                        $accountSnapshots
                    );

                    return [
                        'snapshot' => $snapshot,
                        'anchor_date' => $anchor['anchor_date'] ?? null,
                        'anchor_type' => $anchor['anchor_type'] ?? null,
                    ];
                },
                $accountSnapshots
            );
        }

        return [
            'accounts' => $accountViews,
            'snapshots_by_account' => $snapshotsByAccount,
            'transactions' => $transactions,
            'cash_flow' => $this->summarizeCashFlow($transactions),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function assertNoProhibitedFields(array $input): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key)) {
                continue;
            }

            if (in_array(strtolower($key), self::PROHIBITED_KEYS, true)) {
                throw new AccountValidationException(
                    $key,
                    'Banking passwords, PINs, and full account or payment identifiers are not accepted.'
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new AccountValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredText(array $input, string $field, int $maximumLength, string $message): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new AccountValidationException($field, $message);
        }

        $trimmed = trim($value);
        $length = preg_match_all('/./us', $trimmed);

        if ($trimmed === '' || $length === false || $length > $maximumLength) {
            throw new AccountValidationException($field, $message);
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function optionalText(array $input, string $field, int $maximumLength): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new AccountValidationException($field, 'Enter valid text.');
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        $length = preg_match_all('/./us', $trimmed);

        if ($length === false || $length > $maximumLength) {
            throw new AccountValidationException($field, sprintf('Must not exceed %d characters.', $maximumLength));
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function optionalUnboundedText(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new AccountValidationException($field, 'Enter valid text.');
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function optionalMaskedIdentifier(array $input): ?string
    {
        if (!array_key_exists('identifier_masked', $input) || $input['identifier_masked'] === null) {
            return null;
        }

        $value = $input['identifier_masked'];

        if (!is_string($value)) {
            throw new AccountValidationException(
                'identifier_masked',
                'Provide only a non-identifying label or masked suffix.'
            );
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        try {
            Account::assertSafeMaskedIdentifier($trimmed);
        } catch (InvalidArgumentException) {
            throw new AccountValidationException(
                'identifier_masked',
                'Provide only a non-identifying label or masked suffix (never a full account number, PIN, or credential).'
            );
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredSignedAmount(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new AccountValidationException($field, 'Enter a whole-rupiah integer amount.');
        }

        try {
            return (string) Money::fromIdr($value);
        } catch (InvalidArgumentException $exception) {
            throw new AccountValidationException($field, 'Enter a whole-rupiah integer amount.', $exception);
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredPositiveAmount(array $input, string $field): string
    {
        $normalized = $this->requiredSignedAmount($input, $field);

        if (str_starts_with($normalized, '-') || $normalized === '0') {
            throw new AccountValidationException($field, 'Enter a positive whole-rupiah amount.');
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredDate(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        if (
            !is_string($value)
            || preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            throw new AccountValidationException($field, 'Select a valid calendar date.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function optionalId(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) && !is_int($value)) {
            throw new AccountValidationException($field, 'This identifier is invalid.');
        }

        $id = (string) $value;
        $this->assertId($id, $field);

        return $id;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function optionalSeedKey(array $input, string $field, int $maximumLength): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (
            !is_string($value)
            || strlen($value) > $maximumLength
            || preg_match('/\A[\x20-\x7E]+\z/', $value) !== 1
        ) {
            throw new AccountValidationException($field, sprintf('Seed key must be printable ASCII up to %d characters.', $maximumLength));
        }

        return $value;
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new AccountValidationException($field, 'This identifier is invalid.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
