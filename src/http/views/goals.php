<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Goal;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$begin = static function (string $action, string $method = 'POST') use ($csrfToken, $escape): void {
    ?>
    <form class="entry-form" action="<?= $escape($action) ?>" method="post" data-goal-form data-http-method="<?= $escape($method) ?>">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p class="field-error" role="alert" data-goal-error tabindex="-1" hidden></p>
    <?php
};
$finish = static function (string $label) use ($escape): void {
    ?>
        <button class="button button-primary" type="submit"><?= $escape($label) ?></button>
    </form>
    <?php
};
$goalFields = static function (?Goal $goal = null) use ($escape): void {
    ?>
    <div class="form-field"><label>Name <input name="name" maxlength="120" required value="<?= $escape($goal?->name ?? '') ?>"></label></div>
    <div class="form-field"><label>Target amount (IDR) <input name="target_amount" inputmode="numeric" pattern="[0-9]+" required value="<?= $escape($goal?->targetAmount ?? '') ?>"></label></div>
    <div class="form-field"><label>Target date <input type="date" name="target_date" required value="<?= $escape($goal?->targetDate ?? '') ?>"></label></div>
    <?php
};
?>
<section class="card">
    <h2>Create a goal</h2>
    <p>Progress entries track goals only; they do not create or change account movements.</p>
    <p class="status-message" role="status" aria-live="polite" data-goal-success tabindex="-1"></p>
    <?php $begin('/goals'); ?>
    <?php $goalFields(); ?>
    <?php $finish('Create goal'); ?>
</section>
<?php foreach (['active' => 'Active goals', 'archived' => 'Archived goals'] as $status => $heading): ?>
    <section aria-label="<?= $escape($heading) ?>">
        <h2><?= $escape($heading) ?></h2>
        <?php $matching = array_filter($goals, static fn (Goal $goal): bool => $goal->status === $status); ?>
        <?php if ($matching === []): ?><p>No <?= $escape($status) ?> goals.</p><?php endif; ?>
        <div class="content-grid">
            <?php foreach ($matching as $goal): ?>
                <?php $path = '/goals/' . rawurlencode($goal->id); ?>
                <article class="card goal-card">
                    <h3><?= $escape($goal->name) ?></h3>
                    <dl class="summary-list">
                        <div><dt>Target</dt><dd>Rp <?= $escape($goal->targetAmount) ?></dd></div>
                        <div><dt>Target date</dt><dd><?= $escape($goal->targetDate) ?></dd></div>
                        <div><dt>Progress</dt><dd>Rp <?= $escape($goal->progress()) ?></dd></div>
                        <div><dt>Remaining</dt><dd>Rp <?= $escape($goal->remaining()) ?></dd></div>
                    </dl>
                    <?php if ($status === 'active'): ?>
                    <details>
                        <summary>Edit goal</summary>
                        <?php $begin($path, 'PATCH'); ?>
                        <?php $goalFields($goal); ?>
                        <?php $finish('Save changes'); ?>
                    </details>
                    <details>
                        <summary>Add progress</summary>
                        <?php $begin($path . '/progress-entries'); ?>
                        <div class="form-field"><label>Date <input type="date" name="date" required></label></div>
                        <div class="form-field"><label>Amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
                        <div class="form-field"><label>Existing transaction ID (optional) <input name="transaction_id" inputmode="numeric" pattern="[0-9]+"></label></div>
                        <?php $finish('Add progress'); ?>
                    </details>
                    <?php else: ?>
                        <p>Archived goals cannot be edited or receive new progress. Existing entries can still be corrected or deleted.</p>
                    <?php endif; ?>
                    <details>
                        <summary>Progress history</summary>
                        <?php if ($goal->entries === []): ?><p>No progress recorded yet.</p><?php endif; ?>
                        <ul>
                            <?php foreach ($goal->entries as $entry): ?>
                                <li>
                                    <?= $escape($entry->date) ?>: Rp <?= $escape($entry->amount) ?><?= $entry->transactionId === null ? '' : ' (transaction ' . $escape($entry->transactionId) . ')' ?>
                                    <details>
                                        <summary>Correct progress entry</summary>
                                        <?php $entryPath = '/records/' . rawurlencode($entry->id) . '?record_type=goal_progress_entry'; ?>
                                        <?php $begin($entryPath, 'PUT'); ?>
                                        <div class="form-field"><label>Date <input type="date" name="date" required value="<?= $escape($entry->date) ?>"></label></div>
                                        <div class="form-field"><label>Amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required value="<?= $escape($entry->amount) ?>"></label></div>
                                        <?php $finish('Save progress correction'); ?>
                                    </details>
                                    <?php $begin('/records/' . rawurlencode($entry->id) . '?record_type=goal_progress_entry', 'DELETE'); ?>
                                    <?php $finish('Delete progress entry'); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                    <?php if ($status === 'active'): ?>
                        <?php $begin($path . '/archive'); ?>
                        <?php $finish('Archive goal'); ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
