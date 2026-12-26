<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\BalanceSnapshot;
use FinTrack\Domain\Finance\Transaction;

if (!isset($overview) || !is_array($overview)) {
    throw new InvalidArgumentException('Account overview data is invalid.');
}

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

$accountEntries = $overview['accounts'] ?? [];
$snapshotsByAccount = $overview['snapshots_by_account'] ?? [];
$transactions = $overview['transactions'] ?? [];
$cashFlow = $overview['cash_flow'] ?? [
    'income_total' => '0',
    'expense_total' => '0',
    'transfer_total' => '0',
    'card_payment_total' => '0',
    'net_cash_flow' => '0',
];

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$formatIdr = static function (string $amount): string {
    $negative = str_starts_with($amount, '-');
    $digits = $negative ? substr($amount, 1) : $amount;

    return 'Rp ' . ($negative ? '-' : '') . preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits);
};
$typeLabels = [
    'bank' => 'Bank account',
    'cash' => 'Cash',
    'card' => 'Card',
    'digital_wallet' => 'Digital wallet',
];
$txTypeLabels = [
    'income' => 'Income',
    'expense' => 'Expense',
    'transfer' => 'Transfer (not counted as expense)',
    'rental_deposit_receipt' => 'Rental deposit receipt (liability)',
    'rental_deposit_refund' => 'Rental deposit refund (liability)',
    'card_payment' => 'Card payment (not counted as expense)',
];
$reviewLabels = [
    'matched' => 'Matched',
    'needs_review' => 'Needs review',
    'underdetermined' => 'Underdetermined (no prior confirmed anchor)',
    'confirmed' => 'Confirmed anchor',
    'unreviewed' => 'Unreviewed',
];
$accountNamesById = [];

foreach ($accountEntries as $entry) {
    /** @var Account $account */
    $account = $entry['account'];
    $accountNamesById[$account->id] = $account->name;
}
?>
<section class="card accounts-summary-card" aria-labelledby="accounts-cash-flow-heading">
    <h2 id="accounts-cash-flow-heading">Cash-flow classification summary</h2>
    <p class="field-help">
        Transfers, card payments, and void records are excluded from income, expenses, and net cash flow so movements are never double counted.
        Rental deposit receipts and refunds affect net cash flow but are not income or expenses.
    </p>
    <dl class="summary-list accounts-cash-flow-list">
        <div><dt>Posted income</dt><dd><?= $escape($formatIdr((string) $cashFlow['income_total'])) ?></dd></div>
        <div><dt>Posted expenses</dt><dd><?= $escape($formatIdr((string) $cashFlow['expense_total'])) ?></dd></div>
        <div><dt>Net cash flow</dt><dd><?= $escape($formatIdr((string) $cashFlow['net_cash_flow'])) ?></dd></div>
        <div><dt>Transfers (excluded)</dt><dd><?= $escape($formatIdr((string) $cashFlow['transfer_total'])) ?></dd></div>
        <div><dt>Card payments (excluded)</dt><dd><?= $escape($formatIdr((string) $cashFlow['card_payment_total'])) ?></dd></div>
    </dl>
</section>

<div class="content-grid accounts-content-grid">
    <section class="card" aria-labelledby="account-create-heading">
        <h2 id="account-create-heading">Add account or wallet</h2>
        <p class="field-help">
            Enter only a non-identifying label or masked suffix (for example, <code>****1234</code>). Never enter full account numbers, passwords, PINs, or CVVs.
        </p>
        <form
            class="entry-form"
            action="/accounts"
            method="post"
            data-accounts-json-form
            novalidate
        >
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-accounts-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="account-name">Account name</label>
                <input
                    id="account-name"
                    name="name"
                    type="text"
                    maxlength="120"
                    required
                    aria-describedby="account-name-error"
                >
                <p class="field-error" id="account-name-error" data-accounts-error="name" hidden></p>
            </div>
            <div class="form-field">
                <label for="account-provider">Provider (optional)</label>
                <input
                    id="account-provider"
                    name="provider"
                    type="text"
                    maxlength="120"
                    aria-describedby="account-provider-error"
                >
                <p class="field-error" id="account-provider-error" data-accounts-error="provider" hidden></p>
            </div>
            <div class="form-field">
                <label for="account-type">Account type</label>
                <select
                    id="account-type"
                    name="account_type"
                    required
                    aria-describedby="account-type-error"
                >
                    <option value="bank">Bank account</option>
                    <option value="cash">Cash</option>
                    <option value="card">Card</option>
                    <option value="digital_wallet">Digital wallet</option>
                </select>
                <p class="field-error" id="account-type-error" data-accounts-error="account_type" hidden></p>
            </div>
            <div class="form-field">
                <label for="account-identifier-masked">Masked suffix or label (optional)</label>
                <input
                    id="account-identifier-masked"
                    name="identifier_masked"
                    type="text"
                    maxlength="64"
                    autocomplete="off"
                    aria-describedby="account-identifier-help account-identifier-error"
                >
                <p class="field-help" id="account-identifier-help">Suffix or label only — full numbers and credentials are rejected.</p>
                <p class="field-error" id="account-identifier-error" data-accounts-error="identifier_masked" hidden></p>
            </div>
            <div class="form-field">
                <label for="account-opening-balance">Confirmed opening balance (IDR)</label>
                <input
                    id="account-opening-balance"
                    name="opening_balance"
                    type="text"
                    inputmode="numeric"
                    required
                    aria-describedby="account-opening-balance-error"
                >
                <p class="field-error" id="account-opening-balance-error" data-accounts-error="opening_balance" hidden></p>
            </div>
            <div class="form-field">
                <label for="account-opening-date">Opening / cutoff date</label>
                <input
                    id="account-opening-date"
                    name="opening_date"
                    type="date"
                    required
                    aria-describedby="account-opening-date-error"
                >
                <p class="field-error" id="account-opening-date-error" data-accounts-error="opening_date" hidden></p>
            </div>
            <button class="button button-primary" type="submit">Add account</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>

    <section class="card" aria-labelledby="snapshot-entry-heading">
        <h2 id="snapshot-entry-heading">Record balance snapshot</h2>
        <p class="field-help">
            Snapshots are compared exactly against the prior confirmed anchor plus posted transactions through the snapshot date. Reported balances are never changed.
        </p>
        <form
            class="entry-form"
            action="/accounts"
            method="post"
            data-accounts-json-form
            data-snapshot-form
            novalidate
        >
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-accounts-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="snapshot-account-id">Account</label>
                <select
                    id="snapshot-account-id"
                    name="account_id"
                    required
                    aria-describedby="snapshot-account-error"
                >
                    <option value="">Select an account</option>
                    <?php foreach ($accountEntries as $entry): ?>
                        <?php /** @var Account $account */ $account = $entry['account']; ?>
                        <?php if ($account->status !== 'active') {
                            continue;
                        } ?>
                        <option value="<?= $escape($account->id) ?>">
                            <?= $escape($account->name) ?> (<?= $escape($typeLabels[$account->accountType] ?? $account->accountType) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="field-error" id="snapshot-account-error" data-accounts-error="account_id" hidden></p>
            </div>
            <div class="form-field">
                <label for="snapshot-date">Snapshot date</label>
                <input
                    id="snapshot-date"
                    name="snapshot_date"
                    type="date"
                    required
                    aria-describedby="snapshot-date-error"
                >
                <p class="field-error" id="snapshot-date-error" data-accounts-error="snapshot_date" hidden></p>
            </div>
            <div class="form-field">
                <label for="snapshot-reported-balance">Reported end-of-day balance (IDR)</label>
                <input
                    id="snapshot-reported-balance"
                    name="reported_balance"
                    type="text"
                    inputmode="numeric"
                    required
                    aria-describedby="snapshot-reported-balance-error"
                >
                <p class="field-error" id="snapshot-reported-balance-error" data-accounts-error="reported_balance" hidden></p>
            </div>
            <button class="button button-secondary" type="submit">Save snapshot</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>
</div>

<section class="card accounts-list-card" aria-labelledby="accounts-list-heading">
    <h2 id="accounts-list-heading">Your accounts and reconciliation</h2>
    <?php if ($accountEntries === []): ?>
        <p class="bill-empty-state" role="status">No accounts have been added yet.</p>
    <?php else: ?>
        <div class="accounts-review-list">
            <?php foreach ($accountEntries as $entry): ?>
                <?php
                /** @var Account $account */
                $account = $entry['account'];
                $liveBalance = (string) $entry['live_balance'];
                $accountSnapshots = $snapshotsByAccount[$account->id] ?? [];
                ?>
                <article class="account-review-item">
                    <header class="account-review-header">
                        <div>
                            <h3><?= $escape($account->name) ?></h3>
                            <p class="account-meta">
                                <?= $escape($typeLabels[$account->accountType] ?? $account->accountType) ?>
                                <?php if ($account->provider !== null): ?>
                                    — <?= $escape($account->provider) ?>
                                <?php endif; ?>
                                <?php if ($account->identifierMasked !== null): ?>
                                    (<?= $escape($account->identifierMasked) ?>)
                                <?php endif; ?>
                                — Status: <?= $escape($account->status) ?>
                            </p>
                        </div>
                        <strong class="account-live-balance"><?= $escape($formatIdr($liveBalance)) ?></strong>
                    </header>
                    <dl class="summary-list">
                        <div>
                            <dt>Opening balance (cutoff <?= $escape($account->openingDate) ?>)</dt>
                            <dd><?= $escape($formatIdr($account->openingBalance)) ?></dd>
                        </div>
                        <div>
                            <dt>Calculated live balance</dt>
                            <dd><?= $escape($formatIdr($liveBalance)) ?></dd>
                        </div>
                    </dl>
                    <form
                        class="account-status-form"
                        action="/accounts/<?= $escape(rawurlencode($account->id)) ?>"
                        method="post"
                        data-accounts-json-form
                        data-http-method="PATCH"
                        novalidate
                    >
                        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                        <input
                            type="hidden"
                            name="status"
                            value="<?= $account->status === 'active' ? 'archived' : 'active' ?>"
                        >
                        <p class="field-error" data-accounts-global-error role="alert" tabindex="-1" hidden></p>
                        <button class="button button-secondary" type="submit">
                            <?= $account->status === 'active' ? 'Archive account' : 'Reactivate account' ?>
                        </button>
                        <p class="status-message" role="status" aria-live="polite"></p>
                    </form>

                    <h4>Balance snapshots</h4>
                    <?php if ($accountSnapshots === []): ?>
                        <p class="field-help">No snapshots recorded for this account yet.</p>
                    <?php else: ?>
                        <ul class="snapshot-list">
                            <?php foreach ($accountSnapshots as $snapshotEntry): ?>
                                <?php
                                /** @var BalanceSnapshot $snapshot */
                                $snapshot = $snapshotEntry['snapshot'];
                                $anchorDate = $snapshotEntry['anchor_date'];
                                $anchorType = $snapshotEntry['anchor_type'];
                                $statusLabel = $reviewLabels[$snapshot->reviewStatus] ?? $snapshot->reviewStatus;
                                $anchorLabel = $anchorDate === null
                                    ? 'None (underdetermined)'
                                    : ($anchorType === 'confirmed_snapshot'
                                        ? 'Confirmed snapshot (' . $anchorDate . ')'
                                        : 'Opening balance (' . $anchorDate . ')');
                                ?>
                                <li class="snapshot-item">
                                    <div class="snapshot-header">
                                        <strong><?= $escape($snapshot->snapshotDate) ?></strong>
                                        <span class="snapshot-status snapshot-status-<?= $escape($snapshot->reviewStatus) ?>">
                                            <?= $escape($statusLabel) ?>
                                        </span>
                                    </div>
                                    <dl class="summary-list">
                                        <div><dt>Reported</dt><dd><?= $escape($formatIdr($snapshot->reportedBalance)) ?></dd></div>
                                        <div>
                                            <dt>Calculated</dt>
                                            <dd><?= $snapshot->calculatedBalance === null ? 'Unavailable' : $escape($formatIdr($snapshot->calculatedBalance)) ?></dd>
                                        </div>
                                        <div>
                                            <dt>Difference</dt>
                                            <dd><?= $snapshot->difference === null ? 'Unavailable' : $escape($formatIdr($snapshot->difference)) ?></dd>
                                        </div>
                                        <div><dt>Anchor</dt><dd><?= $escape($anchorLabel) ?></dd></div>
                                    </dl>
                                    <?php if ($snapshot->reviewStatus === 'matched'): ?>
                                        <p class="field-help">A matching balance does not prove history is complete.</p>
                                    <?php elseif ($snapshot->reviewStatus === 'needs_review'): ?>
                                        <p class="field-help">Difference preserved for review; reported balance was not altered.</p>
                                    <?php elseif ($snapshot->reviewStatus === 'underdetermined'): ?>
                                        <p class="field-help">No prior confirmed balance anchor exists for this date; interval remains unresolved.</p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="content-grid accounts-transactions-grid">
    <section class="card" aria-labelledby="transaction-create-heading">
        <h2 id="transaction-create-heading">Record transaction</h2>
        <form
            class="entry-form"
            action="/transactions"
            method="post"
            data-accounts-json-form
            novalidate
        >
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-accounts-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="transaction-type">Transaction type</label>
                <select id="transaction-type" name="transaction_type" required aria-describedby="transaction-type-error">
                    <option value="expense">Expense</option>
                    <option value="income">Income</option>
                    <option value="transfer">Transfer (between accounts)</option>
                    <option value="card_payment">Card payment (funding to card)</option>
                </select>
                <p class="field-error" id="transaction-type-error" data-accounts-error="transaction_type" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-status">Status</label>
                <select id="transaction-status" name="status" required aria-describedby="transaction-status-error">
                    <option value="posted">Posted</option>
                    <option value="void">Void (no balance effect)</option>
                </select>
                <p class="field-error" id="transaction-status-error" data-accounts-error="status" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-amount">Amount (IDR)</label>
                <input id="transaction-amount" name="amount" type="text" inputmode="numeric" pattern="[0-9]+" required aria-describedby="transaction-amount-error">
                <p class="field-error" id="transaction-amount-error" data-accounts-error="amount" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-date">Date</label>
                <input id="transaction-date" name="date" type="date" required aria-describedby="transaction-date-error">
                <p class="field-error" id="transaction-date-error" data-accounts-error="date" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-category">Category</label>
                <input id="transaction-category" name="category" type="text" maxlength="100" required aria-describedby="transaction-category-error">
                <p class="field-error" id="transaction-category-error" data-accounts-error="category" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-account-id">Account</label>
                <select id="transaction-account-id" name="account_id" aria-describedby="transaction-account-error">
                    <option value="">Select an account</option>
                    <?php foreach ($accountEntries as $entry): ?>
                        <?php /** @var Account $account */ $account = $entry['account']; ?>
                        <?php if ($account->status !== 'active') {
                            continue;
                        } ?>
                        <option value="<?= $escape($account->id) ?>"><?= $escape($account->name) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field-error" id="transaction-account-error" data-accounts-error="account_id" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-counter-account-id">Counter account (transfers &amp; card payments)</label>
                <select id="transaction-counter-account-id" name="counter_account_id" aria-describedby="transaction-counter-error">
                    <option value="">Not applicable</option>
                    <?php foreach ($accountEntries as $entry): ?>
                        <?php /** @var Account $account */ $account = $entry['account']; ?>
                        <?php if ($account->status !== 'active') {
                            continue;
                        } ?>
                        <option value="<?= $escape($account->id) ?>"><?= $escape($account->name) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field-error" id="transaction-counter-error" data-accounts-error="counter_account_id" hidden></p>
            </div>
            <div class="form-field">
                <label for="transaction-notes">Notes (optional)</label>
                <textarea id="transaction-notes" name="notes" rows="2" aria-describedby="transaction-notes-error"></textarea>
                <p class="field-error" id="transaction-notes-error" data-accounts-error="notes" hidden></p>
            </div>
            <button class="button button-primary" type="submit">Save transaction</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>

    <section class="card" aria-labelledby="transactions-list-heading">
        <h2 id="transactions-list-heading">Recent transactions</h2>
        <?php if ($transactions === []): ?>
            <p class="bill-empty-state" role="status">No transactions recorded yet.</p>
        <?php else: ?>
            <ul class="transaction-list">
                <?php foreach ($transactions as $transaction): ?>
                    <?php /** @var Transaction $transaction */ ?>
                    <li class="transaction-item">
                        <div class="transaction-header">
                            <strong><?= $escape($transaction->category) ?></strong>
                            <span><?= $escape($formatIdr($transaction->amount)) ?></span>
                        </div>
                        <p class="transaction-meta">
                            <?= $escape($transaction->date) ?>
                            — <?= $escape($txTypeLabels[$transaction->transactionType] ?? $transaction->transactionType) ?>
                            — <?= $escape($transaction->status) ?>
                        </p>
                        <?php if ($transaction->accountId !== null): ?>
                            <p class="field-help">
                                Account: <?= $escape($accountNamesById[$transaction->accountId] ?? ('#' . $transaction->accountId)) ?>
                                <?php if ($transaction->counterAccountId !== null): ?>
                                    → <?= $escape($accountNamesById[$transaction->counterAccountId] ?? ('#' . $transaction->counterAccountId)) ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($transaction->notes !== null && $transaction->notes !== ''): ?>
                            <p class="field-help"><?= $escape($transaction->notes) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
