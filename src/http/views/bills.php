<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Bill;
use FinTrack\Domain\Finance\BillSeries;

if (!isset($month) || !is_string($month)) {
    throw new InvalidArgumentException('A bill month is required.');
}

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

if (!isset($bills) || !is_array($bills) || !isset($series) || !is_array($series)) {
    throw new InvalidArgumentException('The bill review data is invalid.');
}

foreach ($bills as $bill) {
    if (!$bill instanceof Bill) {
        throw new InvalidArgumentException('The bill review contains invalid data.');
    }
}

foreach ($series as $billSeries) {
    if (!$billSeries instanceof BillSeries) {
        throw new InvalidArgumentException('The bill series review contains invalid data.');
    }
}

$paymentAccounts ??= [];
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
$today = date('Y-m-d');
?>
<section class="card bill-period-card" aria-labelledby="bill-period-heading">
    <h2 id="bill-period-heading">Review a month</h2>
    <form class="month-filter" action="/bills" method="get">
        <div class="form-field">
            <label for="bill-month">Bill month</label>
            <input
                id="bill-month"
                name="month"
                type="month"
                value="<?= $escape($month) ?>"
                required
            >
        </div>
        <button class="button button-secondary" type="submit">Review month</button>
    </form>
    <p class="field-help">Bills appear in their due month and, after settlement, in their payment month.</p>
</section>

<div class="content-grid bill-entry-grid">
    <section class="card" aria-labelledby="one-time-bill-heading">
        <h2 id="one-time-bill-heading">Add a one-time bill</h2>
        <form class="entry-form bill-form" action="/bills" method="post" data-bill-json-form novalidate>
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="bill-name">Bill name</label>
                <input id="bill-name" name="name" type="text" maxlength="120" required aria-describedby="bill-name-error">
                <p class="field-error" id="bill-name-error" data-bill-error="name" hidden></p>
            </div>
            <div class="form-field">
                <label for="bill-category">Category</label>
                <input id="bill-category" name="category" type="text" maxlength="100" required aria-describedby="bill-category-error">
                <p class="field-error" id="bill-category-error" data-bill-error="category" hidden></p>
            </div>
            <div class="form-field">
                <label for="bill-due-date">Due date</label>
                <input id="bill-due-date" name="due_date" type="date" required aria-describedby="bill-due-date-error">
                <p class="field-error" id="bill-due-date-error" data-bill-error="due_date" hidden></p>
            </div>
            <div class="form-field">
                <label for="bill-notes">Notes (optional)</label>
                <textarea id="bill-notes" name="notes" rows="3" aria-describedby="bill-notes-error"></textarea>
                <p class="field-error" id="bill-notes-error" data-bill-error="notes" hidden></p>
            </div>
            <button class="button button-primary" type="submit">Save unpaid bill</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>

    <section class="card" aria-labelledby="series-create-heading">
        <h2 id="series-create-heading">Set up a recurring bill</h2>
        <form class="entry-form bill-form" action="/bill-series" method="post" data-bill-json-form novalidate>
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="series-name">Bill name</label>
                <input id="series-name" name="name" type="text" maxlength="120" required aria-describedby="series-name-error">
                <p class="field-error" id="series-name-error" data-bill-error="name" hidden></p>
            </div>
            <div class="form-field">
                <label for="series-category">Category</label>
                <input id="series-category" name="category" type="text" maxlength="100" required aria-describedby="series-category-error">
                <p class="field-error" id="series-category-error" data-bill-error="category" hidden></p>
            </div>
            <div class="form-field">
                <label for="series-recurrence">Repeat</label>
                <select id="series-recurrence" name="recurrence" required aria-describedby="series-recurrence-error">
                    <option value="monthly">Monthly</option>
                    <option value="quarterly">Quarterly</option>
                    <option value="yearly">Yearly</option>
                </select>
                <p class="field-error" id="series-recurrence-error" data-bill-error="recurrence" hidden></p>
            </div>
            <div class="form-field">
                <label for="series-anchor-date">First due date</label>
                <input id="series-anchor-date" name="anchor_due_date" type="date" required aria-describedby="series-anchor-date-error">
                <p class="field-error" id="series-anchor-date-error" data-bill-error="anchor_due_date" hidden></p>
            </div>
            <div class="form-field">
                <label for="series-notes">Notes (optional)</label>
                <textarea id="series-notes" name="notes" rows="3" aria-describedby="series-notes-error"></textarea>
                <p class="field-error" id="series-notes-error" data-bill-error="notes" hidden></p>
            </div>
            <p class="field-help">Each bill occurrence is created only after you review and approve it.</p>
            <button class="button button-primary" type="submit">Save recurring schedule</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>
</div>

<section class="card bill-review-card" aria-labelledby="bill-review-heading">
    <h2 id="bill-review-heading">Bills due or paid in <?= $escape($month) ?></h2>
    <?php if ($bills === []): ?>
        <p class="bill-empty-state" role="status">No bills are due or paid in this month.</p>
    <?php else: ?>
        <div class="bill-review-list">
            <?php foreach ($bills as $bill): ?>
                <?php $status = $bill->statusOn($today); ?>
                <article class="bill-review-item" aria-labelledby="bill-<?= $escape($bill->id) ?>-heading">
                    <header class="bill-review-header">
                        <div>
                            <h3 id="bill-<?= $escape($bill->id) ?>-heading"><?= $escape($bill->name) ?></h3>
                            <p class="bill-category"><?= $escape($bill->category) ?></p>
                        </div>
                        <span class="bill-status"><?= $escape(ucfirst($status)) ?></span>
                    </header>
                    <dl class="summary-list">
                        <div><dt>Due date</dt><dd><?= $escape($bill->dueDate) ?></dd></div>
                        <?php if ($bill->paidDate !== null): ?>
                            <div><dt>Paid date</dt><dd><?= $escape($bill->paidDate) ?></dd></div>
                            <div><dt>Actual amount</dt><dd><?= $escape($formatIdr($bill->actualAmount ?? '0')) ?></dd></div>
                        <?php endif; ?>
                        <?php if ($bill->paymentMethod !== null): ?>
                            <div><dt>Payment method</dt><dd><?= $escape($bill->paymentMethod) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($bill->notes !== null && $bill->notes !== ''): ?>
                        <p class="bill-note"><strong>Bill note:</strong> <?= $escape($bill->notes) ?></p>
                    <?php endif; ?>
                    <?php if ($bill->settlementNotes !== null && $bill->settlementNotes !== ''): ?>
                        <p class="bill-note"><strong>Settlement note:</strong> <?= $escape($bill->settlementNotes) ?></p>
                    <?php endif; ?>
                    <?php if (!in_array($bill->status, ['paid', 'cancelled'], true)): ?>
                        <?php if ($bill->changeable): ?>
                        <details>
                            <summary>Correct bill</summary>
                            <form class="entry-form bill-form" action="/bills/<?= $escape(rawurlencode($bill->id)) ?>" method="post" data-bill-json-form data-http-method="PUT" novalidate>
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                                <p class="field-help">Due-period totals will update; payment history and the ledger will not change. Linked bills cannot be changed without reconciliation.</p>
                                <div class="form-field"><label>Name <input name="name" value="<?= $escape($bill->name) ?>" maxlength="120" required></label></div>
                                <div class="form-field"><label>Category <input name="category" value="<?= $escape($bill->category) ?>" maxlength="100" required></label></div>
                                <div class="form-field"><label>Due date <input type="date" name="due_date" value="<?= $escape($bill->dueDate) ?>" required></label></div>
                                <div class="form-field"><label>Notes <textarea name="notes"><?= $escape($bill->notes ?? '') ?></textarea></label></div>
                                <button class="button button-secondary" type="submit">Save correction</button>
                                <p class="status-message" role="status" aria-live="polite"></p>
                            </form>
                        </details>
                        <form class="entry-form bill-form" action="/bills/<?= $escape(rawurlencode($bill->id)) ?>/cancel" method="post" data-bill-json-form data-confirm="Cancel this bill? Its history will be retained." novalidate>
                            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                            <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                            <button class="button button-secondary" type="submit">Cancel bill</button>
                            <p class="status-message" role="status" aria-live="polite"></p>
                        </form>
                        <?php endif; ?>
                        <details class="bill-settlement-details">
                            <summary class="button button-secondary">Settle bill</summary>
                            <form
                                class="entry-form bill-form"
                                action="/bills/<?= $escape(rawurlencode($bill->id)) ?>/settlements"
                                method="post"
                                data-bill-json-form
                                novalidate
                            >
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                                <div class="form-field">
                                    <label for="settlement-<?= $escape($bill->id) ?>-amount">Actual amount (IDR)</label>
                                    <input
                                        id="settlement-<?= $escape($bill->id) ?>-amount"
                                        name="actual_amount"
                                        type="text"
                                        inputmode="numeric"
                                        pattern="[0-9]+"
                                        required
                                        aria-describedby="settlement-<?= $escape($bill->id) ?>-amount-error"
                                    >
                                    <p class="field-error" id="settlement-<?= $escape($bill->id) ?>-amount-error" data-bill-error="actual_amount" hidden></p>
                                </div>
                                <div class="form-field">
                                    <label for="settlement-<?= $escape($bill->id) ?>-date">Payment date</label>
                                    <input
                                        id="settlement-<?= $escape($bill->id) ?>-date"
                                        name="paid_date"
                                        type="date"
                                        value="<?= $escape($today) ?>"
                                        required
                                        aria-describedby="settlement-<?= $escape($bill->id) ?>-date-error"
                                    >
                                    <p class="field-error" id="settlement-<?= $escape($bill->id) ?>-date-error" data-bill-error="paid_date" hidden></p>
                                </div>
                                <div class="form-field">
                                    <label for="settlement-<?= $escape($bill->id) ?>-account">Payment account (optional)</label>
                                    <select
                                        id="settlement-<?= $escape($bill->id) ?>-account"
                                        name="payment_account_id"
                                        aria-describedby="settlement-<?= $escape($bill->id) ?>-account-error"
                                    >
                                        <option value="">No account linked</option>
                                        <?php foreach ($paymentAccounts as $account): ?>
                                            <?php
                                            $accountLabel = $account['name'] . ' (' . str_replace('_', ' ', $account['account_type']) . ')';
                                            if ($account['identifier_masked'] !== null) {
                                                $accountLabel .= ' - ' . $account['identifier_masked'];
                                            }
                                            ?>
                                            <option value="<?= $escape($account['id']) ?>"><?= $escape($accountLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="field-error" id="settlement-<?= $escape($bill->id) ?>-account-error" data-bill-error="payment_account_id" hidden></p>
                                </div>
                                <div class="form-field">
                                    <label for="settlement-<?= $escape($bill->id) ?>-method">Payment method (optional)</label>
                                    <input
                                        id="settlement-<?= $escape($bill->id) ?>-method"
                                        name="payment_method"
                                        type="text"
                                        maxlength="120"
                                        aria-describedby="settlement-<?= $escape($bill->id) ?>-method-error"
                                    >
                                    <p class="field-error" id="settlement-<?= $escape($bill->id) ?>-method-error" data-bill-error="payment_method" hidden></p>
                                </div>
                                <div class="form-field">
                                    <label for="settlement-<?= $escape($bill->id) ?>-notes">Settlement notes (optional)</label>
                                    <textarea
                                        id="settlement-<?= $escape($bill->id) ?>-notes"
                                        name="notes"
                                        rows="3"
                                        aria-describedby="settlement-<?= $escape($bill->id) ?>-notes-error"
                                    ></textarea>
                                    <p class="field-error" id="settlement-<?= $escape($bill->id) ?>-notes-error" data-bill-error="notes" hidden></p>
                                </div>
                                <button class="button button-primary" type="submit">Save settlement</button>
                                <p class="status-message" role="status" aria-live="polite"></p>
                            </form>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="card bill-series-card" aria-labelledby="bill-series-heading">
    <h2 id="bill-series-heading">Recurring schedules</h2>
    <?php if ($series === []): ?>
        <p class="bill-empty-state" role="status">No recurring schedules have been saved.</p>
    <?php else: ?>
        <div class="bill-series-list">
            <?php foreach ($series as $billSeries): ?>
                <?php $seriesId = $billSeries->id; ?>
                <article class="bill-series-item" aria-labelledby="series-<?= $escape($seriesId) ?>-heading">
                    <header class="bill-review-header">
                        <div>
                            <h3 id="series-<?= $escape($seriesId) ?>-heading"><?= $escape($billSeries->name) ?></h3>
                            <p class="bill-category"><?= $escape($billSeries->category) ?></p>
                        </div>
                        <span class="bill-status"><?= $escape(ucfirst($billSeries->status)) ?></span>
                    </header>
                    <p>Next due <?= $escape($billSeries->nextDueDate) ?> - <?= $escape(ucfirst($billSeries->recurrence)) ?></p>
                    <form
                        class="bill-inline-form"
                        action="/bill-series/<?= $escape(rawurlencode($seriesId)) ?>/occurrences"
                        method="post"
                        data-bill-json-form
                        novalidate
                    >
                        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="expected_due_date" value="<?= $escape($billSeries->nextDueDate) ?>">
                        <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                        <button class="button button-primary" type="submit" <?= $billSeries->status !== 'active' ? 'disabled' : '' ?>>
                            Approve next occurrence
                        </button>
                        <p class="status-message" role="status" aria-live="polite"></p>
                    </form>
                    <details class="bill-series-edit">
                        <summary class="button button-secondary">Change future schedule</summary>
                        <form
                            class="entry-form bill-form"
                            action="/bill-series/<?= $escape(rawurlencode($seriesId)) ?>"
                            method="post"
                            data-bill-json-form
                            data-http-method="PUT"
                            novalidate
                        >
                            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                            <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                            <div class="form-field">
                                <label for="series-<?= $escape($seriesId) ?>-name">Bill name</label>
                                <input id="series-<?= $escape($seriesId) ?>-name" name="name" type="text" maxlength="120" value="<?= $escape($billSeries->name) ?>" required aria-describedby="series-<?= $escape($seriesId) ?>-name-error">
                                <p class="field-error" id="series-<?= $escape($seriesId) ?>-name-error" data-bill-error="name" hidden></p>
                            </div>
                            <div class="form-field">
                                <label for="series-<?= $escape($seriesId) ?>-category">Category</label>
                                <input id="series-<?= $escape($seriesId) ?>-category" name="category" type="text" maxlength="100" value="<?= $escape($billSeries->category) ?>" required aria-describedby="series-<?= $escape($seriesId) ?>-category-error">
                                <p class="field-error" id="series-<?= $escape($seriesId) ?>-category-error" data-bill-error="category" hidden></p>
                            </div>
                            <div class="form-field">
                                <label for="series-<?= $escape($seriesId) ?>-recurrence">Repeat</label>
                                <select id="series-<?= $escape($seriesId) ?>-recurrence" name="recurrence" required aria-describedby="series-<?= $escape($seriesId) ?>-recurrence-error">
                                    <?php foreach (['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'] as $value => $label): ?>
                                        <option value="<?= $escape($value) ?>" <?= $billSeries->recurrence === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="field-error" id="series-<?= $escape($seriesId) ?>-recurrence-error" data-bill-error="recurrence" hidden></p>
                            </div>
                            <div class="form-field">
                                <label for="series-<?= $escape($seriesId) ?>-next-date">Next due date and new anchor</label>
                                <input id="series-<?= $escape($seriesId) ?>-next-date" name="next_due_date" type="date" value="<?= $escape($billSeries->nextDueDate) ?>" required aria-describedby="series-<?= $escape($seriesId) ?>-next-date-error">
                                <p class="field-error" id="series-<?= $escape($seriesId) ?>-next-date-error" data-bill-error="next_due_date" hidden></p>
                            </div>
                            <div class="form-field">
                                <label for="series-<?= $escape($seriesId) ?>-notes">Notes (optional)</label>
                                <textarea id="series-<?= $escape($seriesId) ?>-notes" name="notes" rows="3" aria-describedby="series-<?= $escape($seriesId) ?>-notes-error"><?= $escape($billSeries->notes ?? '') ?></textarea>
                                <p class="field-error" id="series-<?= $escape($seriesId) ?>-notes-error" data-bill-error="notes" hidden></p>
                            </div>
                            <button class="button button-secondary" type="submit">Save future schedule</button>
                            <p class="status-message" role="status" aria-live="polite"></p>
                        </form>
                    </details>
                    <div class="bill-series-actions" role="group" aria-label="Change schedule status">
                        <?php foreach (['active' => 'Activate', 'paused' => 'Pause', 'inactive' => 'Inactivate'] as $statusValue => $statusLabel): ?>
                            <?php if ($billSeries->status !== $statusValue): ?>
                                <form
                                    action="/bill-series/<?= $escape(rawurlencode($seriesId)) ?>/status"
                                    method="post"
                                    data-bill-json-form
                                    novalidate
                                >
                                    <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="status" value="<?= $escape($statusValue) ?>">
                                    <p class="field-error" data-bill-global-error role="alert" tabindex="-1" hidden></p>
                                    <button class="button button-secondary" type="submit"><?= $escape($statusLabel) ?> series</button>
                                    <p class="status-message" role="status" aria-live="polite"></p>
                                </form>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
