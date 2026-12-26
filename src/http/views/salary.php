<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\IncomeRecord;

if (!isset($earningPeriod) || !is_string($earningPeriod)) {
    throw new InvalidArgumentException('A salary earning period is required.');
}

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

if (!isset($incomeRecords) || !is_array($incomeRecords)) {
    throw new InvalidArgumentException('Salary review data is invalid.');
}

foreach ($incomeRecords as $incomeRecord) {
    if (!$incomeRecord instanceof IncomeRecord) {
        throw new InvalidArgumentException('Salary review contains invalid data.');
    }
}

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
?>
<section class="card salary-period-card" aria-labelledby="salary-period-heading">
    <h2 id="salary-period-heading">Review an earning period</h2>
    <form class="month-filter" action="/salary" method="get">
        <div class="form-field">
            <label for="salary-period">Earning period</label>
            <input id="salary-period" name="earning_period" type="month" value="<?= $escape($earningPeriod) ?>" required>
        </div>
        <button class="button button-secondary" type="submit">Review period</button>
    </form>
</section>

<div class="content-grid salary-content-grid">
    <section class="card" aria-labelledby="salary-entry-heading">
        <h2 id="salary-entry-heading">Record take-home salary</h2>
        <form class="entry-form salary-form" action="/income" method="post" data-salary-json-form novalidate>
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <p class="field-error" data-salary-global-error role="alert" tabindex="-1" hidden></p>
            <div class="form-field">
                <label for="salary-amount">Take-home amount (IDR)</label>
                <input
                    id="salary-amount"
                    name="amount"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]+"
                    required
                    aria-describedby="salary-amount-error"
                >
                <p class="field-error" id="salary-amount-error" data-salary-error="amount" hidden></p>
            </div>
            <div class="form-field">
                <label for="salary-earning-period">Earning period</label>
                <input
                    id="salary-earning-period"
                    name="earning_period"
                    type="month"
                    value="<?= $escape($earningPeriod) ?>"
                    required
                    aria-describedby="salary-earning-period-error"
                >
                <p class="field-error" id="salary-earning-period-error" data-salary-error="earning_period" hidden></p>
            </div>
            <div class="form-field">
                <label for="salary-received-date">Received date (optional)</label>
                <input
                    id="salary-received-date"
                    name="received_date"
                    type="date"
                    aria-describedby="salary-received-date-error"
                >
                <p class="field-error" id="salary-received-date-error" data-salary-error="received_date" hidden></p>
            </div>
            <div class="form-field">
                <label for="salary-source-name">Source (optional)</label>
                <input
                    id="salary-source-name"
                    name="source_name"
                    type="text"
                    maxlength="200"
                    aria-describedby="salary-source-name-error"
                >
                <p class="field-error" id="salary-source-name-error" data-salary-error="source_name" hidden></p>
            </div>
            <div class="form-field">
                <label for="salary-notes">Notes (optional)</label>
                <textarea id="salary-notes" name="notes" rows="3" aria-describedby="salary-notes-error"></textarea>
                <p class="field-error" id="salary-notes-error" data-salary-error="notes" hidden></p>
            </div>
            <button class="button button-primary" type="submit">Save salary summary</button>
            <p class="status-message" role="status" aria-live="polite"></p>
        </form>
    </section>

    <section class="card salary-review-card" aria-labelledby="salary-review-heading">
        <h2 id="salary-review-heading">Saved salary records</h2>
        <?php if ($incomeRecords === []): ?>
            <p class="bill-empty-state" role="status">No salary records are saved for this period.</p>
        <?php else: ?>
            <div class="salary-review-list">
                <?php foreach ($incomeRecords as $income): ?>
                    <?php $reconciliation = $income->componentReconciliation(); ?>
                    <article class="salary-review-item" aria-labelledby="salary-<?= $escape($income->id) ?>-heading">
                        <header class="salary-review-header">
                            <div>
                                <h3 id="salary-<?= $escape($income->id) ?>-heading">
                                    <?= $escape($income->sourceName ?? 'Salary') ?>
                                </h3>
                                <p><?= $escape($income->earningPeriod) ?> &middot; <?= $escape($income->status) ?></p>
                            </div>
                            <strong><?= $escape($formatIdr($income->amount)) ?></strong>
                        </header>
                        <dl class="summary-list">
                            <div><dt>Take-home amount</dt><dd><?= $escape($formatIdr($income->amount)) ?></dd></div>
                            <?php if ($income->receivedDate !== null): ?>
                                <div><dt>Received date</dt><dd><?= $escape($income->receivedDate) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($income->fiscalYear !== null): ?>
                                <div><dt>Fiscal year</dt><dd><?= $income->fiscalYear ?></dd></div>
                            <?php endif; ?>
                            <?php if ($income->fiscalQuarter !== null): ?>
                                <div><dt>Fiscal quarter</dt><dd><?= $income->fiscalQuarter ?></dd></div>
                            <?php endif; ?>
                        </dl>
                        <?php if ($income->notes !== null && $income->notes !== ''): ?>
                            <p class="field-help"><?= $escape($income->notes) ?></p>
                        <?php endif; ?>

                        <h4>Salary components</h4>
                        <?php if ($income->components === []): ?>
                            <p>No components have been added.</p>
                        <?php else: ?>
                            <ul class="salary-component-list">
                                <?php foreach ($income->components as $component): ?>
                                    <li>
                                        <span><?= $escape($component->componentType) ?></span>
                                        <span><?= $escape($formatIdr($component->amount)) ?></span>
                                        <?php if ($component->notes !== null && $component->notes !== ''): ?>
                                            <span><?= $escape($component->notes) ?></span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <div class="salary-reconciliation" role="<?= $reconciliation !== null && !$reconciliation['matches'] ? 'alert' : 'status' ?>">
                            <?php if ($reconciliation === null): ?>
                                <p>Add a non-take-home component to compare the component total with take-home pay.</p>
                            <?php elseif ($reconciliation['matches']): ?>
                                <p>Component total matches take-home pay: <?= $escape($formatIdr($reconciliation['component_total'])) ?>.</p>
                            <?php else: ?>
                                <p>
                                    Mismatch to review: component total <?= $escape($formatIdr($reconciliation['component_total'])) ?>;
                                    take-home amount <?= $escape($formatIdr($reconciliation['take_home_amount'])) ?>;
                                    difference <?= $escape($formatIdr($reconciliation['difference'])) ?>.
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if ($income->changeable): ?>
                        <details>
                            <summary>Correct salary</summary>
                            <form class="entry-form salary-form" action="/income/<?= $escape(rawurlencode($income->id)) ?>" method="post" data-salary-json-form data-http-method="PUT" data-salary-correction novalidate>
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <p class="field-error" data-salary-global-error role="alert" tabindex="-1" hidden></p>
                                <p class="field-help">All components must reconcile to take-home pay. Income totals will update; the ledger will not change. Linked and approved records cannot be changed.</p>
                                <div class="form-field"><label>Take-home amount (IDR) <input name="amount" value="<?= $escape($income->amount) ?>" inputmode="numeric" required></label></div>
                                <div class="form-field"><label>Earning period <input type="month" name="earning_period" value="<?= $escape($income->earningPeriod) ?>" required></label></div>
                                <div class="form-field"><label>Received date <input type="date" name="received_date" value="<?= $escape($income->receivedDate ?? '') ?>"></label></div>
                                <?php foreach ($income->components as $component): ?>
                                <fieldset data-salary-component>
                                    <legend>Component <?= $escape($component->id) ?></legend>
                                    <input type="hidden" data-component-id value="<?= $escape($component->id) ?>">
                                    <div class="form-field"><label>Type <input data-component-type value="<?= $escape($component->componentType) ?>" maxlength="60" required></label></div>
                                    <div class="form-field"><label>Amount (IDR) <input data-component-amount value="<?= $escape($component->amount) ?>" inputmode="numeric" required></label></div>
                                    <div class="form-field"><label>Notes <textarea data-component-notes><?= $escape($component->notes ?? '') ?></textarea></label></div>
                                </fieldset>
                                <?php endforeach; ?>
                                <button class="button button-secondary" type="submit">Save correction</button>
                                <p class="status-message" role="status" aria-live="polite"></p>
                            </form>
                        </details>
                        <form class="entry-form salary-form" action="/income/<?= $escape(rawurlencode($income->id)) ?>/void" method="post" data-salary-json-form data-confirm="Void this salary? Its history will be retained." novalidate>
                            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                            <p class="field-error" data-salary-global-error role="alert" tabindex="-1" hidden></p>
                            <button class="button button-secondary" type="submit">Void salary</button>
                            <p class="status-message" role="status" aria-live="polite"></p>
                        </form>
                        <form
                            class="entry-form salary-form salary-component-form"
                            action="/income/<?= $escape(rawurlencode($income->id)) ?>/components"
                            method="post"
                            data-salary-json-form
                            novalidate
                        >
                            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                            <p class="field-error" data-salary-global-error role="alert" tabindex="-1" hidden></p>
                            <h4>Add a component</h4>
                            <div class="form-field">
                                <label for="salary-<?= $escape($income->id) ?>-component-type">Component type</label>
                                <input
                                    id="salary-<?= $escape($income->id) ?>-component-type"
                                    name="component_type"
                                    type="text"
                                    maxlength="60"
                                    required
                                    aria-describedby="salary-<?= $escape($income->id) ?>-component-type-error"
                                >
                                <p
                                    class="field-error"
                                    id="salary-<?= $escape($income->id) ?>-component-type-error"
                                    data-salary-error="component_type"
                                    hidden
                                ></p>
                            </div>
                            <div class="form-field">
                                <label for="salary-<?= $escape($income->id) ?>-component-amount">Amount (IDR)</label>
                                <input
                                    id="salary-<?= $escape($income->id) ?>-component-amount"
                                    name="amount"
                                    type="text"
                                    inputmode="numeric"
                                    required
                                    aria-describedby="salary-<?= $escape($income->id) ?>-component-amount-help salary-<?= $escape($income->id) ?>-component-amount-error"
                                >
                                <p id="salary-<?= $escape($income->id) ?>-component-amount-help" class="field-help">
                                    Enter a signed whole-rupiah amount when needed.
                                </p>
                                <p
                                    class="field-error"
                                    id="salary-<?= $escape($income->id) ?>-component-amount-error"
                                    data-salary-error="amount"
                                    hidden
                                ></p>
                            </div>
                            <div class="form-field">
                                <label for="salary-<?= $escape($income->id) ?>-component-notes">Notes (optional)</label>
                                <textarea
                                    id="salary-<?= $escape($income->id) ?>-component-notes"
                                    name="notes"
                                    rows="2"
                                    aria-describedby="salary-<?= $escape($income->id) ?>-component-notes-error"
                                ></textarea>
                                <p
                                    class="field-error"
                                    id="salary-<?= $escape($income->id) ?>-component-notes-error"
                                    data-salary-error="notes"
                                    hidden
                                ></p>
                            </div>
                            <button class="button button-secondary" type="submit">Save component</button>
                            <p class="status-message" role="status" aria-live="polite"></p>
                        </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
