<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Contribution;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$begin = static function (string $action, string $method = 'POST') use ($csrfToken, $escape): void {
    static $index = 0;
    $index++;
    ?>
    <form class="entry-form" action="<?= $escape($action) ?>" method="post" data-contribution-form data-http-method="<?= $escape($method) ?>">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p id="contribution-error-<?= $index ?>" class="field-error" role="alert" data-contribution-error tabindex="-1" hidden></p>
    <?php
};
$finish = static function (string $label) use ($escape): void {
    ?>
        <button class="button button-primary" type="submit"><?= $escape($label) ?></button>
    </form>
    <?php
};
$fields = static function (?Contribution $record = null) use ($escape): void {
    ?>
    <div class="form-field"><label>Category <select name="category" required>
        <?php foreach (['zakat', 'infaq', 'sadaqah', 'waqf', 'other'] as $category): ?>
            <option value="<?= $escape($category) ?>" <?= $record?->category === $category ? 'selected' : '' ?>><?= $escape(ucfirst($category)) ?></option>
        <?php endforeach; ?>
    </select></label></div>
    <div class="form-field"><label>Amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required value="<?= $escape($record?->amount ?? '') ?>"></label></div>
    <div class="form-field"><label>Date <input type="date" name="date" required value="<?= $escape($record?->date ?? '') ?>"></label></div>
    <div class="form-field"><label>Payment method (optional) <input name="payment_method" maxlength="120" value="<?= $escape($record?->paymentMethod ?? '') ?>"></label></div>
    <div class="form-field"><label>Recipient (optional) <input name="recipient" maxlength="200" value="<?= $escape($record?->recipient ?? '') ?>"></label></div>
    <div class="form-field"><label>Notes (optional) <textarea name="notes" maxlength="4000"><?= $escape($record?->notes ?? '') ?></textarea></label></div>
    <?php
};
$accountsField = static function (bool $editing) use ($accounts, $escape): void {
    ?>
    <div class="form-field">
        <label>Movement choice
            <select name="movement_choice" <?= $editing ? '' : 'required' ?>>
                <option value=""><?= $editing ? 'Keep current account' : 'Choose a movement' ?></option>
                <option value="unallocated">Explicitly unallocated</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="account:<?= $escape((string) $account['id']) ?>"><?= $escape((string) $account['name']) ?></option>
                <?php endforeach; ?>
                <?php if (!$editing): ?><option value="existing">Link an existing expense</option><?php endif; ?>
            </select>
        </label>
        <p class="field-help">Unallocated expenses do not change an account balance. Existing linked expenses are not changed here.</p>
    </div>
    <?php
};
?>
<section class="card">
    <h2>Record actual giving</h2>
    <p>These are actual payments, not estimates.</p>
    <form class="month-filter" method="get" action="/contributions">
        <label>Estimate month <input type="month" name="period" value="<?= $escape($period) ?>" required></label>
        <button class="button button-secondary" type="submit">Review month</button>
    </form>
    <?php if ($summary === null): ?>
        <p>No estimate available for <?= $escape($period) ?>; estimated and remaining amounts are unavailable.</p>
    <?php else: ?>
        <p><?= $escape($summary['disclosure']) ?></p>
        <dl class="summary-list">
            <div><dt>Estimated</dt><dd>Rp <?= $escape($summary['reconciliation']['estimated']) ?></dd></div>
            <div><dt>Paid through today</dt><dd>Rp <?= $escape($summary['reconciliation']['paid']) ?></dd></div>
            <div><dt>Remaining</dt><dd>Rp <?= $escape($summary['reconciliation']['remaining']) ?></dd></div>
        </dl>
        <p>Only same-month zakat payments through today are applied; other giving remains separate.</p>
    <?php endif; ?>
    <p><a href="/zakat?period=<?= $escape(rawurlencode($period)) ?>">Review zakat estimate</a></p>
    <p class="status-message" role="status" aria-live="polite" data-contribution-success tabindex="-1"></p>
    <?php $begin('/contributions'); ?>
    <?php $fields(); ?>
    <?php $accountsField(false); ?>
    <div class="form-field"><label>Existing expense transaction ID (when linking) <input name="transaction_id" inputmode="numeric" pattern="[0-9]+"></label></div>
    <?php $finish('Record contribution'); ?>
</section>
<section aria-label="Actual contributions">
    <h2>Actual contributions</h2>
    <?php if ($contributions === []): ?><p>No contributions recorded yet.</p><?php endif; ?>
    <div class="content-grid">
        <?php foreach ($contributions as $record): ?>
            <article class="card goal-card">
                <h3><?= $escape(ucfirst($record->category)) ?></h3>
                <dl class="summary-list">
                    <div><dt>Amount</dt><dd>Rp <?= $escape($record->amount) ?></dd></div>
                    <div><dt>Date</dt><dd><?= $escape($record->date) ?></dd></div>
                    <div><dt>Movement</dt><dd><?= $escape($record->movementOrigin === 'created' ? 'Created expense' : 'Existing expense') ?><?= $record->accountId === null ? ' (unallocated)' : '' ?></dd></div>
                </dl>
                <details>
                    <summary class="contribution-correction-summary">Correct contribution</summary>
                    <?php $begin('/records/' . rawurlencode($record->id) . '?record_type=contribution', 'PUT'); ?>
                    <?php $fields($record); ?>
                    <?php $accountsField(true); ?>
                    <?php $finish('Save correction'); ?>
                </details>
                <?php $begin('/records/' . rawurlencode($record->id) . '?record_type=contribution', 'DELETE'); ?>
                <?php $finish('Delete contribution'); ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
