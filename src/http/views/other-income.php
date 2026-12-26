<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\IncomeSource;

if (!isset($period) || !is_string($period)) {
    throw new InvalidArgumentException('An other-income reporting period is required.');
}

if (!isset($basis) || !in_array($basis, ['earning_period', 'received_date'], true)) {
    throw new InvalidArgumentException('An other-income reporting basis is required.');
}

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

if (!isset($incomeRecords) || !is_array($incomeRecords) || !isset($incomeSources) || !is_array($incomeSources)) {
    throw new InvalidArgumentException('Other-income review data is invalid.');
}

foreach ($incomeRecords as $incomeRecord) {
    if (!$incomeRecord instanceof IncomeRecord || $incomeRecord->incomeType !== 'other') {
        throw new InvalidArgumentException('Other-income review contains invalid data.');
    }
}

foreach ($incomeSources as $incomeSource) {
    if (!$incomeSource instanceof IncomeSource) {
        throw new InvalidArgumentException('Income-source review contains invalid data.');
    }
}

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$formatIdr = static function (string $amount): string {
    return 'Rp ' . preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $amount);
};
$periodLabel = $basis === 'earning_period' ? 'earning period' : 'received date';
$reviewHeadingId = 'other-income-review-heading';
$returnQuery = '?period=' . rawurlencode($period) . '&basis=' . rawurlencode($basis);
$sourceAction = '/income-sources' . $returnQuery;
?>
<section class="card other-income-period-card" aria-labelledby="other-income-period-heading">
    <h2 id="other-income-period-heading">Review an income period</h2>
    <form class="month-filter other-income-period-filter" action="/other-income" method="get">
        <div class="form-field">
            <label for="other-income-period">Month</label>
            <input id="other-income-period" name="period" type="month" value="<?= $escape($period) ?>" required>
        </div>
        <div class="form-field">
            <label for="other-income-basis">Report by</label>
            <select id="other-income-basis" name="basis" required>
                <option value="earning_period" <?= $basis === 'earning_period' ? 'selected' : '' ?>>Earning period</option>
                <option value="received_date" <?= $basis === 'received_date' ? 'selected' : '' ?>>Received date</option>
            </select>
        </div>
        <button class="button button-secondary" type="submit">Review period</button>
    </form>
    <p class="field-help">
        Showing other income by <?= $escape($periodLabel) ?> in <?= $escape($period) ?>.
        Records without a received date are not assigned to a received-date period.
    </p>
</section>

<div class="content-grid other-income-content-grid">
    <section class="card" aria-labelledby="other-income-entry-heading">
        <h2 id="other-income-entry-heading">Record other income</h2>
        <form
            class="entry-form"
            action="/other-income<?= $escape($returnQuery) ?>"
            method="post"
            data-other-income-json-form
            novalidate
        >
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-other-income-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="other-income-source">Income source</label>
                <select
                    id="other-income-source"
                    name="source_id"
                    required
                    aria-describedby="other-income-source-error"
                >
                    <option value="">Select an active source</option>
                    <?php foreach ($incomeSources as $source): ?>
                        <?php if ($source->status === 'active'): ?>
                            <option value="<?= $escape($source->id) ?>"><?= $escape($source->name) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <p class="field-error" id="other-income-source-error" data-other-income-error="source_id" hidden></p>
            </div>
            <div class="form-field">
                <label for="other-income-amount">Amount (IDR)</label>
                <input
                    id="other-income-amount"
                    name="amount"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]+"
                    required
                    aria-describedby="other-income-amount-error"
                >
                <p class="field-error" id="other-income-amount-error" data-other-income-error="amount" hidden></p>
            </div>
            <div class="form-field">
                <label for="other-income-earning-period">Earning period</label>
                <input
                    id="other-income-earning-period"
                    name="earning_period"
                    type="month"
                    value="<?= $escape($period) ?>"
                    required
                    aria-describedby="other-income-earning-period-error"
                >
                <p
                    class="field-error"
                    id="other-income-earning-period-error"
                    data-other-income-error="earning_period"
                    hidden
                ></p>
            </div>
            <div class="form-field">
                <label for="other-income-received-date">Received date</label>
                <input
                    id="other-income-received-date"
                    name="received_date"
                    type="date"
                    required
                    aria-describedby="other-income-received-date-error"
                >
                <p
                    class="field-error"
                    id="other-income-received-date-error"
                    data-other-income-error="received_date"
                    hidden
                ></p>
            </div>
            <div class="form-field">
                <label for="other-income-notes">Notes (optional)</label>
                <textarea
                    id="other-income-notes"
                    name="notes"
                    rows="3"
                    aria-describedby="other-income-notes-error"
                ></textarea>
                <p class="field-error" id="other-income-notes-error" data-other-income-error="notes" hidden></p>
            </div>
            <div class="form-field">
                <label for="other-income-fiscal-year">Fiscal year (optional)</label>
                <input
                    id="other-income-fiscal-year"
                    name="fiscal_year"
                    type="number"
                    min="0"
                    max="65535"
                    step="1"
                    aria-describedby="other-income-fiscal-year-error"
                >
                <p
                    class="field-error"
                    id="other-income-fiscal-year-error"
                    data-other-income-error="fiscal_year"
                    hidden
                ></p>
            </div>
            <div class="form-field">
                <label for="other-income-fiscal-quarter">Fiscal quarter (optional)</label>
                <select
                    id="other-income-fiscal-quarter"
                    name="fiscal_quarter"
                    aria-describedby="other-income-fiscal-quarter-error"
                >
                    <option value="">Not supplied</option>
                    <option value="1">Q1</option>
                    <option value="2">Q2</option>
                    <option value="3">Q3</option>
                    <option value="4">Q4</option>
                </select>
                <p
                    class="field-error"
                    id="other-income-fiscal-quarter-error"
                    data-other-income-error="fiscal_quarter"
                    hidden
                ></p>
            </div>
            <button class="button button-primary" type="submit">Save other income</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
        <p><a href="/salary">Record or review salary</a></p>
    </section>

    <section class="card other-income-review-card" aria-labelledby="<?= $reviewHeadingId ?>">
        <h2 id="<?= $reviewHeadingId ?>">Saved other income</h2>
        <?php if ($incomeRecords === []): ?>
            <p class="bill-empty-state" role="status">No other-income records match this period basis.</p>
        <?php else: ?>
            <div class="other-income-review-list">
                <?php foreach ($incomeRecords as $income): ?>
                    <article class="other-income-review-item">
                        <header class="other-income-review-header">
                            <div>
                                <h3><?= $escape($income->sourceName ?? 'Other income') ?></h3>
                                <p><?= $escape($formatIdr($income->amount)) ?></p>
                            </div>
                            <span><?= $escape($income->earningPeriod) ?> earning period &middot; <?= $escape($income->status) ?></span>
                        </header>
                        <dl class="summary-list">
                            <div><dt>Received date</dt><dd><?= $escape($income->receivedDate ?? 'Not recorded') ?></dd></div>
                            <?php if ($income->fiscalYear !== null): ?>
                                <div><dt>Fiscal year</dt><dd><?= $income->fiscalYear ?></dd></div>
                            <?php endif; ?>
                            <?php if ($income->fiscalQuarter !== null): ?>
                                <div><dt>Fiscal quarter</dt><dd>Q<?= $income->fiscalQuarter ?></dd></div>
                            <?php endif; ?>
                        </dl>
                        <?php if ($income->notes !== null && $income->notes !== ''): ?>
                            <p class="field-help"><?= $escape($income->notes) ?></p>
                        <?php endif; ?>
                        <?php if ($income->changeable): ?>
                        <details>
                            <summary>Correct income</summary>
                            <form class="entry-form" action="/other-income/<?= $escape(rawurlencode($income->id)) ?>" method="post" data-other-income-json-form data-http-method="PUT" novalidate>
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <p class="field-error" data-other-income-global-error role="alert" tabindex="-1" hidden></p>
                                <p class="field-help">Income totals will update; the ledger will not change. Linked income cannot be changed without reconciliation.</p>
                                <div class="form-field"><label>Amount (IDR) <input name="amount" value="<?= $escape($income->amount) ?>" inputmode="numeric" required></label></div>
                                <div class="form-field"><label>Earning period <input type="month" name="earning_period" value="<?= $escape($income->earningPeriod) ?>" required></label></div>
                                <div class="form-field"><label>Received date <input type="date" name="received_date" value="<?= $escape($income->receivedDate ?? '') ?>" required></label></div>
                                <button class="button button-secondary" type="submit">Save correction</button>
                                <p class="status-message" role="status" aria-live="polite"></p>
                            </form>
                        </details>
                        <form class="entry-form" action="/other-income/<?= $escape(rawurlencode($income->id)) ?>/void" method="post" data-other-income-json-form data-confirm="Void this income? Its history will be retained." novalidate>
                            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                            <p class="field-error" data-other-income-global-error role="alert" tabindex="-1" hidden></p>
                            <button class="button button-secondary" type="submit">Void income</button>
                            <p class="status-message" role="status" aria-live="polite"></p>
                        </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card income-sources-card" aria-labelledby="income-sources-heading">
    <h2 id="income-sources-heading">Manage income sources</h2>
    <form
        class="entry-form income-source-form"
        action="<?= $escape($sourceAction) ?>"
        method="post"
        data-other-income-json-form
        novalidate
    >
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p class="field-error" data-other-income-global-error role="alert" tabindex="-1" hidden></p>
        <div class="form-field">
            <label for="income-source-name">New source name</label>
            <input
                id="income-source-name"
                name="name"
                type="text"
                maxlength="120"
                required
                aria-describedby="income-source-name-error"
            >
            <p class="field-error" id="income-source-name-error" data-other-income-error="name" hidden></p>
        </div>
        <button class="button button-secondary" type="submit">Add source</button>
        <p class="status-message" role="status" aria-live="polite"></p>
    </form>

    <?php if ($incomeSources === []): ?>
        <p class="bill-empty-state" role="status">No income sources have been defined.</p>
    <?php else: ?>
        <ul class="income-source-list">
            <?php foreach ($incomeSources as $source): ?>
                <li class="income-source-item">
                    <span><?= $escape($source->name) ?> — <?= $escape($source->status) ?></span>
                    <form
                        action="/income-sources/<?= $escape(rawurlencode($source->id) . $returnQuery) ?>"
                        method="post"
                        data-other-income-json-form
                        data-http-method="PATCH"
                        novalidate
                    >
                        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                        <input
                            type="hidden"
                            name="status"
                            value="<?= $source->status === 'active' ? 'inactive' : 'active' ?>"
                        >
                        <p class="field-error" data-other-income-global-error role="alert" tabindex="-1" hidden></p>
                        <button class="button button-secondary" type="submit">
                            <?= $source->status === 'active' ? 'Deactivate source' : 'Reactivate source' ?>
                        </button>
                        <p class="status-message" role="status" aria-live="polite"></p>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
