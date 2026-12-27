<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = [
    'electricity' => 'Electricity',
    'water' => 'Water',
    'phone_mobile' => 'Phone/mobile',
    'internet' => 'Internet',
    'household' => 'Household',
    'vehicle_fuel_maintenance' => 'Vehicle fuel/maintenance',
];
?>
<section class="card">
    <h2>Consumption filters</h2>
    <form class="entry-form month-filter" method="get" action="/consumption">
        <div class="form-field"><label for="consumption-start">Start date
            <input id="consumption-start" type="date" name="start_date" value="<?= $escape($start) ?>" required>
        </label></div>
        <div class="form-field"><label for="consumption-end">End date
            <input id="consumption-end" type="date" name="end_date" value="<?= $escape($end) ?>" required>
        </label></div>
        <div class="form-field"><label for="consumption-category">Category
            <select id="consumption-category" name="category">
                <option value="">All categories</option>
                <?php foreach ($labels as $value => $label): ?>
                    <option value="<?= $escape($value) ?>" <?= $category === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label></div>
        <button class="button button-primary" type="submit">Apply filters</button>
    </form>
</section>
<section class="card">
    <h2>Category totals</h2>
    <ul>
        <?php foreach ($report['totals'] as $total): ?>
            <li><?= $escape($labels[$total['category']] ?? $total['category']) ?>: Rp <?= $escape($total['amount']) ?></li>
        <?php endforeach; ?>
    </ul>
    <p><?= $escape($report['unit_comparison_policy']) ?></p>
</section>
<section class="card">
    <h2>Add consumption</h2>
    <form class="entry-form" action="/consumption" method="post" data-consumption-form>
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p class="field-error" role="alert" data-consumption-error hidden></p>
        <div class="form-field"><label>Category
            <select name="category" required>
                <?php foreach ($labels as $value => $label): ?>
                    <option value="<?= $escape($value) ?>"><?= $escape($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label></div>
        <div class="form-field"><label>Date<input type="date" name="date" required></label></div>
        <div class="form-field"><label>Amount (IDR)<input type="number" name="amount" min="1" step="1" required></label></div>
        <div class="form-field"><label>Usage quantity (optional)<input type="text" name="quantity"></label></div>
        <div class="form-field"><label>Usage unit (optional)<input type="text" name="unit" maxlength="32"></label></div>
        <div class="form-field"><label>Source name<input type="text" name="source_name" maxlength="200"></label></div>
        <div class="form-field"><label>Notes<textarea name="notes" maxlength="5000"></textarea></label></div>
        <button class="button button-primary" type="submit">Save consumption</button>
    </form>
</section>
<section class="card">
    <h2>Underlying records</h2>
    <?php if ($records === []): ?>
        <p>No consumption records for this period.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($records as $record): ?>
                <li>
                    <?= $escape($record->date) ?> —
                    <?= $escape($labels[$record->category]) ?> —
                    Rp <?= $escape($record->amount) ?>
                    <?php if ($record->quantity !== null): ?> — <?= $escape($record->quantity) ?> <?= $escape($record->unit ?? '') ?><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
