<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\MonthlyBudget;

if (!isset($yearMonth) || !is_string($yearMonth)) {
    throw new InvalidArgumentException('A budget month is required.');
}

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

if ($budget !== null && !$budget instanceof MonthlyBudget) {
    throw new InvalidArgumentException('The budget view received invalid data.');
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
$lineItems = $budget === null ? [] : array_values(array_filter(
    $budget->lineItems(),
    static fn (array $item): bool => $item['status'] === 'active'
));
if ($lineItems === []) {
    $lineItems = [[
    'id' => null,
    'name' => '',
    'category' => '',
    'planned_amount' => '',
    ]];
}
$action = $budget === null ? '/budgets' : '/budgets/' . rawurlencode($budget->id);
$method = $budget === null ? 'POST' : 'PUT';
?>
<section class="card budget-period-card" aria-labelledby="budget-period-heading">
    <h2 id="budget-period-heading">Choose a month</h2>
    <form class="month-filter" action="/budgets" method="get">
        <div class="form-field">
            <label for="budget-month">Budget month</label>
            <input
                id="budget-month"
                name="year_month"
                type="month"
                value="<?= $escape($yearMonth) ?>"
                required
                aria-describedby="budget-month-error"
            >
            <p id="budget-month-error" class="field-error" data-month-error hidden></p>
        </div>
        <button class="button button-secondary" type="submit">Review month</button>
    </form>
</section>

<?php if ($budget === null): ?>
    <p class="budget-empty-state" role="status">
        No budget is saved for <?= $escape($yearMonth) ?> yet. Add planned line items below.
    </p>
<?php endif; ?>
<?php if ($budget !== null): ?>
    <p role="status">Budget status: <?= $escape($budget->status) ?></p>
    <?php if ($budget->status !== 'archived'): ?>
        <form action="/budgets/<?= $escape(rawurlencode($budget->id)) ?>/archive" method="post" data-budget-archive>
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <button class="button button-secondary" type="submit">Archive budget</button>
            <p class="field-error" role="alert" data-budget-archive-error hidden></p>
        </form>
    <?php endif; ?>
<?php endif; ?>

<div class="content-grid budget-content-grid<?= $budget === null ? ' budget-entry-grid' : '' ?>">
    <?php if ($budget === null || $budget->status !== 'archived'): ?>
    <section class="card" aria-labelledby="budget-form-heading">
        <h2 id="budget-form-heading"><?= $budget === null ? 'Create a monthly budget' : 'Edit planned amounts' ?></h2>
        <form
            class="entry-form"
            action="<?= $escape($action) ?>"
            method="post"
            data-budget-form
            data-http-method="<?= $escape($method) ?>"
            data-budget-month="<?= $escape($yearMonth) ?>"
            novalidate
        >
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <?php if ($budget === null): ?>
                <input type="hidden" name="year_month" value="<?= $escape($yearMonth) ?>">
            <?php endif; ?>
            <p class="field-error" data-budget-global-error role="alert" tabindex="-1" hidden></p>
            <div class="budget-line-items" data-budget-line-items>
                <?php foreach ($lineItems as $index => $lineItem): ?>
                    <?php
                    $lineItemId = is_string($lineItem['id'] ?? null) ? $lineItem['id'] : null;
                    $nameId = 'budget-line-' . $index . '-name';
                    $categoryId = 'budget-line-' . $index . '-category';
                    $plannedId = 'budget-line-' . $index . '-planned';
                    ?>
                    <fieldset class="budget-line" data-budget-line data-line-index="<?= $index ?>">
                        <legend>Line item <?= $index + 1 ?></legend>
                        <?php if ($lineItemId !== null): ?>
                            <input
                                type="hidden"
                                name="line_items[<?= $index ?>][id]"
                                value="<?= $escape($lineItemId) ?>"
                                data-line-item-id
                            >
                        <?php endif; ?>
                        <div class="form-field">
                            <label for="<?= $escape($nameId) ?>">Name</label>
                            <input
                                id="<?= $escape($nameId) ?>"
                                name="line_items[<?= $index ?>][name]"
                                type="text"
                                maxlength="120"
                                value="<?= $escape((string) $lineItem['name']) ?>"
                                required
                                data-line-name
                                aria-describedby="<?= $escape($nameId) ?>-error"
                            >
                            <p id="<?= $escape($nameId) ?>-error" class="field-error" data-field-error="line_items.<?= $index ?>.name" hidden></p>
                        </div>
                        <div class="form-field">
                            <label for="<?= $escape($categoryId) ?>">Category</label>
                            <input
                                id="<?= $escape($categoryId) ?>"
                                name="line_items[<?= $index ?>][category]"
                                type="text"
                                maxlength="80"
                                value="<?= $escape((string) $lineItem['category']) ?>"
                                required
                                data-line-category
                                aria-describedby="<?= $escape($categoryId) ?>-error"
                            >
                            <p id="<?= $escape($categoryId) ?>-error" class="field-error" data-field-error="line_items.<?= $index ?>.category" hidden></p>
                        </div>
                        <div class="form-field">
                            <label for="<?= $escape($plannedId) ?>">Planned amount (IDR)</label>
                            <input
                                id="<?= $escape($plannedId) ?>"
                                name="line_items[<?= $index ?>][planned_amount]"
                                type="text"
                                inputmode="numeric"
                                pattern="[0-9]+"
                                value="<?= $escape((string) $lineItem['planned_amount']) ?>"
                                required
                                data-line-planned
                                aria-describedby="<?= $escape($plannedId) ?>-help <?= $escape($plannedId) ?>-error"
                            >
                            <p id="<?= $escape($plannedId) ?>-help" class="field-help">Enter whole rupiah without separators.</p>
                            <p id="<?= $escape($plannedId) ?>-error" class="field-error" data-field-error="line_items.<?= $index ?>.planned_amount" hidden></p>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <template id="budget-line-template">
                <fieldset class="budget-line" data-budget-line data-line-index="__INDEX__">
                    <legend>New line item</legend>
                    <button class="button button-secondary remove-budget-line" type="button" data-remove-budget-line>
                        Remove this line
                    </button>
                    <div class="form-field">
                        <label data-line-name-label>Name</label>
                        <input type="text" maxlength="120" required data-line-name>
                        <p class="field-error" data-field-error hidden></p>
                    </div>
                    <div class="form-field">
                        <label data-line-category-label>Category</label>
                        <input type="text" maxlength="80" required data-line-category>
                        <p class="field-error" data-field-error hidden></p>
                    </div>
                    <div class="form-field">
                        <label data-line-planned-label>Planned amount (IDR)</label>
                        <input type="text" inputmode="numeric" pattern="[0-9]+" required data-line-planned>
                        <p class="field-help">Enter whole rupiah without separators.</p>
                        <p class="field-error" data-field-error hidden></p>
                    </div>
                </fieldset>
            </template>
            <div class="budget-form-actions">
                <button class="button button-secondary" type="button" data-add-budget-line>Add line item</button>
                <button class="button button-primary" type="submit">
                    <?= $budget === null ? 'Create budget' : 'Save planned amounts' ?>
                </button>
            </div>
            <p class="status-message" id="budget-status" role="status" aria-live="polite"></p>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($budget !== null): ?>
        <section class="card budget-review-card" aria-labelledby="budget-review-heading">
            <h2 id="budget-review-heading">Actual spending and variance</h2>
            <p>Variance is planned minus actual: positive is under budget; negative is over budget.</p>
            <div class="budget-review-list">
                <?php foreach ($budget->lineItems() as $lineItem): ?>
                    <?php
                    $actualAmount = (string) $budget->actualAmount($lineItem['id']);
                    $variance = (string) $budget->variance($lineItem['id']);
                    ?>
                    <article class="budget-review-item">
                        <h3><?= $escape($lineItem['name']) ?></h3>
                        <p class="budget-category"><?= $escape($lineItem['category']) ?></p>
                        <p>Status: <?= $escape($lineItem['status']) ?></p>
                        <dl class="summary-list">
                            <div>
                                <dt>Planned</dt>
                                <dd><?= $escape($formatIdr($lineItem['planned_amount'])) ?></dd>
                            </div>
                            <div>
                                <dt>Actual</dt>
                                <dd><?= $escape($formatIdr($actualAmount)) ?></dd>
                            </div>
                            <div>
                                <dt>Variance</dt>
                                <dd><?= $escape($formatIdr($variance)) ?></dd>
                            </div>
                        </dl>
                        <?php if ($budget->status !== 'archived' && $lineItem['status'] === 'active'): ?>
                            <form action="/budgets/<?= $escape(rawurlencode($budget->id)) ?>/lines/<?= $escape(rawurlencode($lineItem['id'])) ?>/retire" method="post" data-budget-retire>
                                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                                <button class="button button-secondary" type="submit">Retire line</button>
                                <p class="field-error" role="alert" data-budget-archive-error hidden></p>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="field-help">Actual spending is read-only and comes from posted, linked expense transactions.</p>
        </section>
    <?php endif; ?>
</div>
