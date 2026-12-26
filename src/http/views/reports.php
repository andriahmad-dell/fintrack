<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$formatIdr = static function (?string $amount): string {
    if ($amount === null) {
        return 'Not recorded';
    }

    $negative = str_starts_with($amount, '-');
    $digits = $negative ? substr($amount, 1) : $amount;

    return 'Rp ' . ($negative ? '-' : '') . preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits);
};
$basisLabel = static fn (string $basis): string => match ($basis) {
    'earning_period' => 'Earning period',
    'received_date' => 'Received date',
    'due_date' => 'Due date',
    'payment_date' => 'Payment date',
    'transaction_date' => 'Transaction date',
    'contribution_date' => 'Contribution date',
    'budget_month' => 'Budget month',
    'snapshot_date' => 'Snapshot date',
    default => 'Source-specific date',
};
$selectionValue = static function (array $query, string $key, string $default): string {
    return is_string($query[$key] ?? null) ? $query[$key] : $default;
};
$errors ??= [];
$periodValue = $selectionValue($query, 'period', date('Y-m'));
$incomeBasisValue = $selectionValue($query, 'income_basis', 'earning_period');
$billBasisValue = $selectionValue($query, 'bill_basis', 'due_date');
?>
<?php if ($drilldown === null): ?>
<section class="card report-filter-card" aria-labelledby="report-filter-heading">
    <h2 id="report-filter-heading">Choose a reporting period</h2>
    <form class="entry-form report-filter-form" action="/reports" method="get">
        <div class="form-field">
            <label for="report-period">Period</label>
            <input
                id="report-period"
                name="period"
                type="text"
                inputmode="text"
                value="<?= $escape($periodValue) ?>"
                required
                aria-describedby="report-period-help<?= isset($errors['period']) ? ' report-period-error' : '' ?>"
                <?= isset($errors['period']) ? 'aria-invalid="true"' : '' ?>
            >
            <p id="report-period-help" class="field-help">Use YYYY-MM, YYYY, or YYYY-MM-DD..YYYY-MM-DD.</p>
            <?php if (isset($errors['period'])): ?>
                <p id="report-period-error" class="field-error" role="alert">
                    <span class="error-prefix">Period:</span> <?= $escape($errors['period']) ?>
                </p>
            <?php endif; ?>
        </div>
        <div class="form-field">
            <label for="income-basis">Income date basis</label>
            <select
                id="income-basis"
                name="income_basis"
                aria-describedby="<?= isset($errors['income_basis']) ? 'income-basis-error' : 'income-basis-help' ?>"
                <?= isset($errors['income_basis']) ? 'aria-invalid="true"' : '' ?>
            >
                <option value="earning_period" <?= $incomeBasisValue === 'earning_period' ? 'selected' : '' ?>>
                    Earning period
                </option>
                <option value="received_date" <?= $incomeBasisValue === 'received_date' ? 'selected' : '' ?>>
                    Received date
                </option>
            </select>
            <?php if (isset($errors['income_basis'])): ?>
                <p id="income-basis-error" class="field-error" role="alert">
                    <span class="error-prefix">Income date basis:</span> <?= $escape($errors['income_basis']) ?>
                </p>
            <?php else: ?>
                <p id="income-basis-help" class="field-help">Earning periods use each calendar month touched by the range.</p>
            <?php endif; ?>
        </div>
        <div class="form-field">
            <label for="bill-basis">Bill date basis</label>
            <select
                id="bill-basis"
                name="bill_basis"
                aria-describedby="<?= isset($errors['bill_basis']) ? 'bill-basis-error' : 'bill-basis-help' ?>"
                <?= isset($errors['bill_basis']) ? 'aria-invalid="true"' : '' ?>
            >
                <option value="due_date" <?= $billBasisValue === 'due_date' ? 'selected' : '' ?>>
                    Due date
                </option>
                <option value="payment_date" <?= $billBasisValue === 'payment_date' ? 'selected' : '' ?>>
                    Payment date
                </option>
            </select>
            <?php if (isset($errors['bill_basis'])): ?>
                <p id="bill-basis-error" class="field-error" role="alert">
                    <span class="error-prefix">Bill date basis:</span> <?= $escape($errors['bill_basis']) ?>
                </p>
            <?php else: ?>
                <p id="bill-basis-help" class="field-help">Due-date results are counts; expected bill amounts are not stored.</p>
            <?php endif; ?>
        </div>
        <button class="button button-primary" type="submit">Review report</button>
    </form>
</section>

<?php if (isset($errors['request'])): ?>
    <p class="field-error" role="alert">
        <span class="error-prefix">Request:</span> <?= $escape($errors['request']) ?>
    </p>
<?php endif; ?>

<?php foreach ($errors as $field => $message): ?>
    <?php if (!in_array($field, ['period', 'income_basis', 'bill_basis', 'request'], true)): ?>
        <p class="field-error" role="alert">
            <span class="error-prefix">Report:</span> <?= $escape($message) ?>
        </p>
    <?php endif; ?>
<?php endforeach; ?>

<?php if ($errors !== [] && $report === null && $drilldown === null): ?>
    <p class="report-empty-state" role="status">Correct the highlighted field to review this report.</p>
<?php endif; ?>
<?php endif; ?>

<?php if ($report !== null): ?>
    <?php
    $period = $report['period'];
    $metrics = $report['metrics'];
    $comparison = $report['comparison'];
    $periodDescription = $period['start_date'] . ' to ' . $period['end_date'];
    $reportLink = static fn (string $metric): string => '/reports/'
        . rawurlencode((string) $period['id']) . '/records?metric=' . rawurlencode($metric)
        . '&period=' . rawurlencode($period['period'])
        . '&income_basis=' . rawurlencode($period['income_basis'])
        . '&bill_basis=' . rawurlencode($period['bill_basis']);
    $snapshotMetric = $metrics['snapshots'] ?? ['basis' => 'snapshot_date', 'count' => 0, 'records' => []];
    ?>
    <p class="report-period-summary" role="status">
        <?= $escape(ucfirst($period['period_type'])) ?> report:
        <strong><?= $escape($periodDescription) ?></strong>.
        Each figure uses its labeled source date basis.
    </p>
    <div class="content-grid report-grid">
        <section class="card report-card" aria-labelledby="report-income-heading">
            <h2 id="report-income-heading">Income</h2>
            <p class="report-value"><?= $escape($formatIdr($metrics['income']['amount'])) ?></p>
            <p class="field-help">
                <?= (int) $metrics['income']['count'] ?> records ·
                <?= $escape($basisLabel($metrics['income']['basis'])) ?>
            </p>
            <a class="report-detail-link" href="<?= $escape($reportLink('income')) ?>">Review income records</a>
        </section>
        <section class="card report-card" aria-labelledby="report-spending-heading">
            <h2 id="report-spending-heading">Actual spending</h2>
            <p class="report-value"><?= $escape($formatIdr($metrics['actual_spending']['amount'])) ?></p>
            <p class="field-help">
                <?= (int) $metrics['actual_spending']['count'] ?> posted expenses ·
                <?= $escape($basisLabel($metrics['actual_spending']['basis'])) ?>.
                Transfers, card payments, and void records are excluded.
            </p>
            <a class="report-detail-link" href="<?= $escape($reportLink('actual_spending')) ?>">Review spending records</a>
        </section>
        <section class="card report-card" aria-labelledby="report-budget-heading">
            <h2 id="report-budget-heading">Budget versus actual</h2>
            <p class="field-help">Based on full calendar months touched: <?= $escape($basisLabel($metrics['budget']['basis'])) ?>.</p>
            <dl class="summary-list">
                <div>
                    <dt>Planned</dt>
                    <dd><?= $escape($formatIdr($metrics['budget']['planned_amount'])) ?></dd>
                </div>
                <div>
                    <dt>Actual</dt>
                    <dd><?= $escape($formatIdr($metrics['budget']['actual_amount'])) ?></dd>
                </div>
                <div>
                    <dt>Variance (planned minus actual)</dt>
                    <dd><?= $escape($formatIdr($metrics['budget']['variance'])) ?></dd>
                </div>
            </dl>
            <div class="report-link-list">
                <a class="report-detail-link" href="<?= $escape($reportLink('budget_planned')) ?>">Review planned records</a>
                <a class="report-detail-link" href="<?= $escape($reportLink('budget_actual')) ?>">Review linked actuals</a>
            </div>
        </section>
        <section class="card report-card" aria-labelledby="report-cash-flow-heading">
            <h2 id="report-cash-flow-heading">Net cash flow</h2>
            <p class="report-value"><?= $escape($formatIdr($metrics['net_cash_flow']['amount'])) ?></p>
            <p class="field-help">
                <?= (int) $metrics['net_cash_flow']['count'] ?> posted income/expense movements ·
                <?= $escape($basisLabel($metrics['net_cash_flow']['basis'])) ?>.
                Transfers and card payments are excluded.
            </p>
            <a class="report-detail-link" href="<?= $escape($reportLink('net_cash_flow')) ?>">Review cash-flow records</a>
        </section>
        <section class="card report-card" aria-labelledby="report-bills-heading">
            <h2 id="report-bills-heading">
                <?= $period['bill_basis'] === 'due_date' ? 'Bills due' : 'Bills paid' ?>
            </h2>
            <?php if ($metrics['bills']['amount_available']): ?>
                <p class="report-value"><?= $escape($formatIdr($metrics['bills']['amount'])) ?></p>
            <?php else: ?>
                <p class="report-value"><?= (int) $metrics['bills']['count'] ?> bills</p>
                <p class="field-help">No expected due amount is saved for these bills.</p>
            <?php endif; ?>
            <p class="field-help">
                <?= (int) $metrics['bills']['count'] ?> matching records ·
                <?= $escape($basisLabel($metrics['bills']['basis'])) ?>
            </p>
            <a class="report-detail-link" href="<?= $escape($reportLink('bills')) ?>">Review bill records</a>
        </section>
        <section class="card report-card" aria-labelledby="report-categories-heading">
            <h2 id="report-categories-heading">Spending by category</h2>
            <p class="field-help">Posted expenses · <?= $escape($basisLabel('transaction_date')) ?>.</p>
            <?php if ($metrics['category_spending'] === []): ?>
                <p class="report-empty-state">No posted expenses were saved for this period.</p>
            <?php else: ?>
                <ul class="report-record-list">
                    <?php foreach ($metrics['category_spending'] as $category): ?>
                        <li>
                            <span>
                                <strong><?= $escape($category['category']) ?></strong>
                                <span class="field-help"><?= (int) $category['count'] ?> records</span>
                            </span>
                            <span class="report-category-value">
                                <strong><?= $escape($formatIdr($category['amount'])) ?></strong>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <a class="report-detail-link" href="<?= $escape($reportLink('category_spending')) ?>">Review all categories</a>
        </section>
        <section class="card report-card" aria-labelledby="report-snapshots-heading">
            <h2 id="report-snapshots-heading">Balance snapshots</h2>
            <p class="field-help">
                <?= (int) $snapshotMetric['count'] ?> records ·
                <?= $escape($basisLabel($snapshotMetric['basis'])) ?>
            </p>
            <?php if ($snapshotMetric['records'] === []): ?>
                <p class="report-empty-state">No snapshots were saved for this period.</p>
            <?php else: ?>
                <ul class="report-record-list">
                    <?php foreach ($snapshotMetric['records'] as $snapshot): ?>
                        <li>
                            <span>
                                <strong><?= $escape($snapshot['description']) ?></strong>
                                <span class="field-help"><?= $escape($snapshot['date']) ?></span>
                            </span>
                            <span class="report-category-value">
                                <strong><?= $escape($formatIdr($snapshot['amount'])) ?></strong>
                                <span class="field-help"><?= $escape($snapshot['review_status']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <a class="report-detail-link" href="<?= $escape($reportLink('snapshots')) ?>">Review snapshot records</a>
        </section>
        <section class="card report-card" aria-labelledby="report-comparison-heading">
            <h2 id="report-comparison-heading">Period comparison</h2>
            <?php if ($comparison === null): ?>
                <p class="report-empty-state">There is no earlier comparable calendar period.</p>
            <?php else: ?>
                <p class="field-help">
                    Previous period:
                    <?= $escape($comparison['period']['start_date']) ?> to
                    <?= $escape($comparison['period']['end_date']) ?>
                </p>
                <dl class="summary-list">
                    <div>
                        <dt>Income (<?= $escape($basisLabel($period['income_basis'])) ?>)</dt>
                        <dd><?= $escape($formatIdr($comparison['metrics']['income']['amount'])) ?></dd>
                    </div>
                    <div>
                        <dt>Actual spending (<?= $escape($basisLabel('transaction_date')) ?>)</dt>
                        <dd><?= $escape($formatIdr($comparison['metrics']['actual_spending']['amount'])) ?></dd>
                    </div>
                    <div>
                        <dt>Net cash flow (<?= $escape($basisLabel('transaction_date')) ?>)</dt>
                        <dd><?= $escape($formatIdr($comparison['metrics']['net_cash_flow']['amount'])) ?></dd>
                    </div>
                </dl>
            <?php endif; ?>
        </section>
        <section class="card report-card" aria-labelledby="report-giving-heading">
            <h2 id="report-giving-heading">Actual contributions</h2>
            <p class="report-value"><?= $escape($formatIdr($metrics['contributions']['amount'])) ?></p>
            <p class="field-help">By contribution date. These amounts are also represented by their single expense movement; they are not added again to cash flow.</p>
            <ul>
                <?php foreach ($metrics['contributions']['categories'] as $category): ?>
                    <li><?= $escape(ucfirst($category['category'])) ?>: <?= $escape($formatIdr($category['amount'])) ?></li>
                <?php endforeach; ?>
            </ul>
            <p>No estimate available; estimated and remaining amounts are unavailable until estimates are implemented.</p>
            <a class="report-detail-link" href="<?= $escape($reportLink('contributions')) ?>">Review contribution records</a>
        </section>
    </div>
    <p class="report-availability-note">
        Reports for goals, rentals, and consumption remain dependent on their source report sections.
    </p>
<?php endif; ?>

<?php if ($drilldown !== null): ?>
    <?php
    $period = $drilldown['period'];
    $metricLabels = [
        'contributions' => 'Contribution records',
        'income' => 'Income records',
        'actual_spending' => 'Actual spending records',
        'budget_planned' => 'Planned budget records',
        'budget_actual' => 'Linked budget actuals',
        'net_cash_flow' => 'Cash-flow records',
        'category_spending' => 'Category spending records',
        'bills' => 'Bill records',
        'snapshots' => 'Balance snapshot records',
    ];
    ?>
    <section class="card report-drilldown-card" aria-labelledby="report-records-heading">
        <p class="field-help">
            <?= $escape($period['start_date']) ?> to <?= $escape($period['end_date']) ?> ·
            <?= $escape($basisLabel($drilldown['basis'])) ?>
        </p>
        <h2 id="report-records-heading"><?= $escape($metricLabels[$drilldown['metric']] ?? 'Report records') ?></h2>
        <a class="report-detail-link" href="/reports?period=<?= rawurlencode($period['period']) ?>&amp;income_basis=<?= rawurlencode($period['income_basis']) ?>&amp;bill_basis=<?= rawurlencode($period['bill_basis']) ?>">
            Back to report
        </a>
        <?php if ($drilldown['records'] === []): ?>
            <p class="report-empty-state" role="status">No saved records match this total.</p>
        <?php else: ?>
            <ul class="report-record-list report-drilldown-list">
                <?php foreach ($drilldown['records'] as $record): ?>
                    <li>
                        <span>
                            <strong><?= $escape($record['description']) ?></strong>
                            <span class="field-help"><?= $escape($record['date']) ?> · <?= $escape($basisLabel($record['basis'])) ?></span>
                            <?php if (isset($record['status'])): ?>
                                <span class="field-help">Status: <?= $escape($record['status']) ?></span>
                            <?php endif; ?>
                            <?php if (array_key_exists('difference', $record) && $record['difference'] !== null): ?>
                                <span class="field-help">Difference: <?= $escape($formatIdr($record['difference'])) ?></span>
                            <?php endif; ?>
                        </span>
                        <strong><?= $escape($formatIdr($record['amount'])) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>
