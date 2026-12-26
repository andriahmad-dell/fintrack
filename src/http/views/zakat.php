<?php

declare(strict_types=1);

use FinTrack\Domain\Zakat\ZakatWorkflowService;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="card" aria-labelledby="zakat-period-heading">
    <h2 id="zakat-period-heading">Review an estimate</h2>
    <p><?= $escape(ZakatWorkflowService::DISCLOSURE) ?></p>
    <form class="month-filter" method="get" action="/zakat">
        <div class="form-field"><label>Month <input type="month" name="period" value="<?= $escape($period) ?>" required></label></div>
        <div class="form-field"><label>Income timing
            <select name="basis">
                <option value="earning_period" <?= $basis === 'earning_period' ? 'selected' : '' ?>>Earning period</option>
                <option value="received_date" <?= $basis === 'received_date' ? 'selected' : '' ?>>Receipt date</option>
            </select>
        </label></div>
        <button class="button button-secondary" type="submit">Review month</button>
    </form>
    <p class="field-help">Income without a receipt date is excluded when using receipt date. Rent is shown once through its linked income record.</p>
    <p class="status-message" role="status" aria-live="polite" data-zakat-success tabindex="-1"></p>
</section>

<section class="card" aria-labelledby="zakat-settings-heading">
    <h2 id="zakat-settings-heading">Default assumptions</h2>
    <p>These are editable defaults, not automatic eligibility selections.</p>
    <form class="entry-form" action="/zakat/settings" method="post" data-zakat-form="settings">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p class="field-error" role="alert" data-zakat-error tabindex="-1" hidden></p>
        <div class="form-field"><label>Salary rate (%) <input name="salary_rate" inputmode="decimal" value="<?= $escape($settings['salary_rate']) ?>" required></label></div>
        <div class="form-field"><label>Rental rate (%) <input name="rental_rate" inputmode="decimal" value="<?= $escape($settings['rental_rate']) ?>" required></label></div>
        <div class="form-field"><label>Other income custom rate (%) <input name="custom_rate" inputmode="decimal" value="<?= $escape($settings['custom_rate'] ?? '') ?>"></label></div>
        <div class="form-field"><label>Default income timing <select name="basis">
            <option value="earning_period" <?= $settings['basis'] === 'earning_period' ? 'selected' : '' ?>>Earning period</option>
            <option value="received_date" <?= $settings['basis'] === 'received_date' ? 'selected' : '' ?>>Receipt date</option>
        </select></label></div>
        <div class="form-field"><label>Default threshold per source (IDR) <input name="threshold" inputmode="numeric" pattern="[0-9]+" value="<?= $escape($settings['threshold']) ?>" required></label></div>
        <div class="form-field"><label>Default deduction per source (IDR) <input name="deduction" inputmode="numeric" pattern="[0-9]+" value="<?= $escape($settings['deduction']) ?>" required></label></div>
        <button class="button button-primary" type="submit">Save defaults</button>
    </form>
</section>

<section class="card" aria-labelledby="zakat-generate-heading">
    <h2 id="zakat-generate-heading">Select income sources</h2>
    <p>Records from each source are combined before its rate, threshold, and deduction are applied. Only selected sources are used.</p>
    <?php if ($sources === []): ?><p>No active income records match this month and timing.</p><?php endif; ?>
    <form class="entry-form" action="/zakat/estimates" method="post" data-zakat-form="estimate">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="period" value="<?= $escape($period) ?>">
        <input type="hidden" name="basis" value="<?= $escape($basis) ?>">
        <p class="field-error" role="alert" data-zakat-error tabindex="-1" hidden></p>
        <?php foreach ($sources as $source): ?>
            <?php $rate = match ($source['kind']) {
                'salary' => $settings['salary_rate'],
                'rental' => $settings['rental_rate'],
                'mixed' => '',
                default => $settings['custom_rate'] ?? '',
            }; ?>
            <?php if ($source['selectable']): ?>
                <fieldset class="card zakat-source" data-zakat-source>
                    <legend><label><input type="checkbox" data-zakat-selected> <?= $escape((string) $source['label']) ?> (<?= $escape((string) $source['kind']) ?>), Rp <?= $escape((string) $source['amount']) ?></label></legend>
                    <input type="hidden" data-zakat-id value="<?= $escape((string) $source['id']) ?>">
                    <p><?= count($source['records']) ?> income record(s) included.</p>
                    <div class="form-field"><label>Rate (%) <input data-zakat-rate inputmode="decimal" value="<?= $escape($rate) ?>"></label></div>
                    <div class="form-field"><label>Threshold (IDR) <input data-zakat-threshold inputmode="numeric" pattern="[0-9]+" value="<?= $escape($settings['threshold']) ?>"></label></div>
                    <div class="form-field"><label>Deduction (IDR) <input data-zakat-deduction inputmode="numeric" pattern="[0-9]+" value="<?= $escape($settings['deduction']) ?>"></label></div>
                </fieldset>
            <?php else: ?>
                <p><?= $escape((string) $source['label']) ?>, Rp <?= $escape((string) $source['amount']) ?>:
                    <?= $source['kind'] === 'conflict' ? 'Resolve the conflicting rental links before estimating.' : 'Assign an income source below before estimating.' ?>
                </p>
            <?php endif; ?>
        <?php endforeach; ?>
        <button class="button button-primary" type="submit">Generate estimate</button>
    </form>
    <noscript>JavaScript is required to save estimate selections.</noscript>
</section>

<section class="card" aria-labelledby="zakat-identify-heading">
    <h2 id="zakat-identify-heading">Identify income sources</h2>
    <p>Assignments are used only for estimates; the original income record and audit history are not changed.</p>
    <?php if ($sourceOptions === []): ?><p><a href="/other-income">Create an active income source</a> before assigning records.</p><?php endif; ?>
    <?php foreach ($sources as $source): ?>
        <?php foreach ($source['records'] as $record): ?>
            <?php if ($record['assignable']): ?>
                <form class="entry-form" action="/zakat/source-assignments" method="post" data-zakat-form="assignment">
                    <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="income_id" value="<?= $escape((string) $record['id']) ?>">
                    <p class="field-error" role="alert" data-zakat-error tabindex="-1" hidden></p>
                    <div class="form-field">
                        <label>Source for income #<?= $escape((string) $record['id']) ?> (Rp <?= $escape((string) $record['amount']) ?>)
                            <select name="source_id" required>
                                <option value="">Choose an active source</option>
                                <?php foreach ($sourceOptions as $option): ?>
                                    <option value="<?= $escape((string) $option['id']) ?>" <?= $record['source_id'] === (string) $option['id'] ? 'selected' : '' ?>><?= $escape((string) $option['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <button class="button button-secondary" type="submit">Assign source</button>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endforeach; ?>
</section>

<?php if ($summary !== null): ?>
<section class="card" aria-labelledby="zakat-current-heading">
    <h2 id="zakat-current-heading">Current estimate for <?= $escape($period) ?></h2>
    <dl class="summary-list">
        <div><dt>Estimated</dt><dd>Rp <?= $escape($summary['reconciliation']['estimated']) ?></dd></div>
        <div><dt>Paid through today</dt><dd>Rp <?= $escape($summary['reconciliation']['paid']) ?></dd></div>
        <div><dt>Remaining</dt><dd>Rp <?= $escape($summary['reconciliation']['remaining']) ?></dd></div>
    </dl>
    <p>Only this month's zakat contributions through today are applied. Other giving is separate.</p>
    <ul>
        <?php foreach ($summary['reconciliation']['payments'] as $payment): ?>
            <li><?= $escape($payment['date']) ?>: Rp <?= $escape($payment['amount']) ?></li>
        <?php endforeach; ?>
    </ul>
    <p><a href="/contributions?period=<?= $escape(rawurlencode($period)) ?>">Review actual contributions</a></p>
</section>
<?php endif; ?>

<section aria-labelledby="zakat-history-heading">
    <h2 id="zakat-history-heading">Estimate history</h2>
    <?php if ($history === []): ?><p>No estimate available for this month.</p><?php endif; ?>
    <?php foreach ($history as $estimate): ?>
        <article class="card">
            <h3><?= $estimate->status === 'current' ? 'Current' : 'Superseded' ?> estimate #<?= $escape($estimate->id) ?></h3>
            <p>Month: <?= $escape($estimate->period) ?>. Timing: <?= $escape((string) $estimate->assumptions['basis']) ?>.</p>
            <p><?= $escape($estimate->formula) ?></p>
            <ul>
                <?php foreach ($estimate->sourceBreakdown as $source): ?>
                    <li><?= $escape((string) $source['label']) ?> (<?= $escape((string) $source['kind']) ?>):
                        Rp <?= $escape((string) $source['amount']) ?>, deduction Rp <?= $escape((string) $source['deduction']) ?>,
                        threshold Rp <?= $escape((string) $source['threshold']) ?>, rate <?= $escape((string) $source['rate']) ?>%,
                        net Rp <?= $escape((string) $source['net']) ?>, estimate Rp <?= $escape((string) $source['result']) ?>.
                        <ul>
                            <?php foreach ($source['records'] as $record): ?>
                                <li>Income #<?= $escape((string) $record['id']) ?>: Rp <?= $escape((string) $record['amount']) ?>,
                                    earned <?= $escape((string) $record['earning_period']) ?>,
                                    received <?= $escape((string) ($record['received_date'] ?? 'not recorded')) ?>.</li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>Estimate: Rp <?= $escape($estimate->result) ?>. Payments applied when generated:
                Rp <?= $escape((string) $estimate->priorPaymentsApplied['paid']) ?> as of <?= $escape((string) $estimate->priorPaymentsApplied['as_of']) ?>.</p>
            <ul>
                <?php foreach ($estimate->priorPaymentsApplied['payments'] as $payment): ?>
                    <li><?= $escape((string) $payment['date']) ?>: Rp <?= $escape((string) $payment['amount']) ?></li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endforeach; ?>
</section>
