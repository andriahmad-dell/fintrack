<?php

declare(strict_types=1);

if (!isset($csrfToken) || !is_string($csrfToken)) {
    throw new InvalidArgumentException('A request token is required.');
}

if (!isset($uploadEnabled) || !is_bool($uploadEnabled)) {
    throw new InvalidArgumentException('Payslip upload availability is required.');
}

if ($review !== null && !is_array($review)) {
    throw new InvalidArgumentException('Payslip review data is invalid.');
}

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$currentReview = $review ?? null;
$reviewId = is_array($currentReview) && is_string($currentReview['id'] ?? null)
    ? $currentReview['id']
    : null;
$fields = is_array($currentReview['extracted_fields'] ?? null) ? $currentReview['extracted_fields'] : [];
$corrections = is_array($currentReview['corrections'] ?? null) ? $currentReview['corrections'] : [];
$fields = array_replace($fields, $corrections);
$lineItems = is_array($corrections['components'] ?? null)
    ? $corrections['components']
    : (is_array($currentReview['line_items'] ?? null) ? $currentReview['line_items'] : []);
$reviewedFields = is_array($currentReview['reviewed_fields'] ?? null) ? $currentReview['reviewed_fields'] : [];
$unknownFields = is_array($currentReview['unknown_fields'] ?? null) ? $currentReview['unknown_fields'] : [];
$fieldFlags = static function (string $field) use ($unknownFields): array {
    return array_values(array_filter(
        $unknownFields,
        static fn (mixed $flag): bool => is_array($flag) && ($flag['field'] ?? null) === $field
    ));
};
$canReview = is_array($currentReview)
    && ($currentReview['approval_status'] ?? null) === 'pending'
    && ($currentReview['extraction_status'] ?? null) === 'extracted'
    && is_string($reviewId);
?>
<section class="card payslip-choice-card" aria-labelledby="payslip-choice-heading">
    <h2 id="payslip-choice-heading">Choose how to record salary</h2>
    <p>Manual salary entry is always available. Payslip values remain drafts and are never saved until you review and approve them.</p>
    <a class="button button-secondary" href="/salary">Enter salary manually</a>
</section>

<?php if ($currentReview === null): ?>
    <section class="card payslip-upload-card" aria-labelledby="payslip-upload-heading">
        <h2 id="payslip-upload-heading">Review a payslip</h2>
        <?php if ($uploadEnabled): ?>
            <form
                class="entry-form"
                action="/payslips"
                method="post"
                enctype="multipart/form-data"
                data-payslip-upload-form
            >
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <div class="form-field">
                    <label for="payslip-file">Payslip file (PDF, JPEG, or PNG; up to 10 MB)</label>
                    <input
                        id="payslip-file"
                        name="payslip"
                        type="file"
                        accept="application/pdf,image/jpeg,image/png"
                        required
                    >
                </div>
                <div class="form-field">
                    <label for="payslip-retention">Keep the original after approval?</label>
                    <select id="payslip-retention" name="source_retention_choice">
                        <option value="delete">No, delete it after approval (default)</option>
                        <option value="retain">Yes, retain it for 30 days after approval</option>
                    </select>
                    <p class="field-help">Unapproved drafts and their private source material expire after 24 hours.</p>
                </div>
                <button class="button button-primary" type="submit">Upload for private review</button>
                <p class="status-message" data-payslip-upload-status role="status" aria-live="polite"></p>
                <p class="field-error" data-payslip-upload-error role="alert" tabindex="-1" hidden></p>
            </form>
        <?php else: ?>
            <p class="payslip-unavailable" role="status">
                Payslip uploads are currently disabled until local extraction, private storage, and cleanup are verified.
                Your manual salary workflow is still available.
            </p>
        <?php endif; ?>
        <p class="field-help">PDF, JPEG, and PNG only. HEIC is not supported. Payslips and extracted text are processed locally; no network fallback is used.</p>
    </section>
<?php else: ?>
    <section class="card payslip-review-card" aria-labelledby="payslip-review-heading">
        <header class="payslip-review-header">
            <div>
                <p class="eyebrow">Review state</p>
                <h2 id="payslip-review-heading"><?= $escape((string) ($currentReview['state'] ?? 'review')) ?></h2>
            </div>
            <p class="payslip-expiry">Draft expires <?= $escape((string) ($currentReview['draft_expires_at'] ?? '')) ?></p>
        </header>

        <?php if (($currentReview['extraction_status'] ?? null) === 'unavailable'): ?>
            <p class="payslip-unavailable" role="status">Local extraction is unavailable. No salary was saved. Use manual salary entry instead.</p>
        <?php elseif (($currentReview['extraction_status'] ?? null) === 'failed'): ?>
            <p class="payslip-unavailable" role="alert">The payslip could not be read locally. No salary was saved. Use manual salary entry or try another file.</p>
        <?php endif; ?>

        <?php if (is_string($currentReview['source_text'] ?? null) && $currentReview['source_text'] !== ''): ?>
            <details class="payslip-evidence">
                <summary>Show extracted source evidence</summary>
                <pre><?= $escape($currentReview['source_text']) ?></pre>
                <?php $nativeWordConfidence = is_array($currentReview['native_ocr_word_confidence'] ?? null)
                    ? $currentReview['native_ocr_word_confidence']
                    : []; ?>
                <?php if ($nativeWordConfidence !== []): ?>
                    <details>
                        <summary>Local OCR word scores (not field scores)</summary>
                        <ul>
                            <?php foreach ($nativeWordConfidence as $word): ?>
                                <?php if (!is_array($word) || !is_string($word['text'] ?? null)): ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <li>
                                    <?= $escape($word['text']) ?>:
                                    <?php if (is_int($word['confidence'] ?? null) || is_float($word['confidence'] ?? null)): ?>
                                        <?= $escape((string) $word['confidence']) ?>%
                                    <?php else: ?>
                                        unscored
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </details>
        <?php endif; ?>

        <?php if ($canReview): ?>
            <p class="payslip-review-instruction">Check every value you reviewed. Correct uncertain or missing values before saving your review.</p>
            <?php if ($unknownFields !== []): ?>
                <section class="payslip-flags" aria-labelledby="payslip-flags-heading">
                    <h3 id="payslip-flags-heading">Fields needing attention</h3>
                    <ul>
                        <?php foreach ($unknownFields as $flag): ?>
                            <?php if (!is_array($flag)): ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <li>
                                <?= $escape((string) ($flag['field'] ?? 'unknown field')) ?>:
                                <?= $escape((string) ($flag['reason'] ?? 'review')) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <form
                class="entry-form payslip-correction-form"
                action="/payslips/<?= $escape(rawurlencode($reviewId)) ?>/review"
                method="post"
                data-payslip-review-form
            >
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <p class="field-error" data-payslip-review-error role="alert" tabindex="-1" hidden></p>
                <?php
                    $salaryFields = [
                        'amount' => ['label' => 'Take-home amount (IDR)', 'type' => 'text', 'inputmode' => 'numeric'],
                        'earning_period' => ['label' => 'Earning period', 'type' => 'month', 'inputmode' => null],
                        'received_date' => ['label' => 'Received date', 'type' => 'date', 'inputmode' => null],
                        'source_name' => ['label' => 'Employer or source', 'type' => 'text', 'inputmode' => null],
                        'notes' => ['label' => 'Notes', 'type' => 'text', 'inputmode' => null],
                    ];
            ?>
                <?php foreach ($salaryFields as $field => $definition): ?>
                    <?php
                    $value = $fields[$field] ?? '';
                    $value = is_string($value) ? $value : '';
                    $flags = $fieldFlags($field);
                    $score = $currentReview['confidence_by_field'][$field] ?? null;
                    $inputId = 'payslip-' . $field;
                    ?>
                    <div class="payslip-field-review">
                        <div class="form-field">
                            <label for="<?= $escape($inputId) ?>"><?= $escape($definition['label']) ?></label>
                            <input
                                id="<?= $escape($inputId) ?>"
                                type="<?= $escape($definition['type']) ?>"
                                name="corrections[<?= $escape($field) ?>]"
                                value="<?= $escape($value) ?>"
                                data-review-value="<?= $escape($field) ?>"
                                <?= $definition['inputmode'] === null ? '' : 'inputmode="' . $escape($definition['inputmode']) . '"' ?>
                            >
                            <?php foreach ($flags as $flag): ?>
                                <p class="field-help">Review flag: <?= $escape((string) ($flag['reason'] ?? 'unknown')) ?></p>
                            <?php endforeach; ?>
                            <?php if ($score === null): ?>
                                <p class="field-help">Confidence: unscored</p>
                            <?php elseif (is_int($score) || is_float($score)): ?>
                                <p class="field-help">Extractor score: <?= $escape((string) $score) ?>%</p>
                            <?php endif; ?>
                        </div>
                        <label class="payslip-confirm-field">
                            <input
                                type="checkbox"
                                name="reviewed_fields[]"
                                value="<?= $escape($field) ?>"
                                <?= in_array($field, $reviewedFields, true) ? 'checked' : '' ?>
                            >
                            I reviewed this value
                        </label>
                    </div>
                <?php endforeach; ?>

                <fieldset class="payslip-line-items">
                    <legend>Salary components</legend>
                    <?php if ($lineItems === []): ?>
                        <p>No components were mapped. Add or correct them only if they appear on your payslip.</p>
                    <?php endif; ?>
                    <?php foreach ($lineItems as $index => $item): ?>
                        <?php if (!is_array($item)): ?>
                            <?php continue; ?>
                        <?php endif; ?>
                        <?php
                            $componentType = is_string($item['component_type'] ?? null)
                                ? $item['component_type']
                                : '';
                        $componentAmount = is_string($item['amount'] ?? null) ? $item['amount'] : '';
                        $typeField = 'components.' . $index . '.component_type';
                        $amountField = 'components.' . $index . '.amount';
                        ?>
                        <div class="payslip-component-row">
                            <div class="form-field">
                                <label for="payslip-component-type-<?= $escape((string) $index) ?>">Component name</label>
                                <input
                                    id="payslip-component-type-<?= $escape((string) $index) ?>"
                                    type="text"
                                    value="<?= $escape($componentType) ?>"
                                    data-review-component="<?= $escape((string) $index) ?>"
                                    data-review-component-field="component_type"
                                >
                            </div>
                            <div class="form-field">
                                <label for="payslip-component-amount-<?= $escape((string) $index) ?>">Component amount (IDR)</label>
                                <input
                                    id="payslip-component-amount-<?= $escape((string) $index) ?>"
                                    type="text"
                                    inputmode="numeric"
                                    value="<?= $escape($componentAmount) ?>"
                                    data-review-component="<?= $escape((string) $index) ?>"
                                    data-review-component-field="amount"
                                >
                            </div>
                            <label class="payslip-confirm-field">
                                <input
                                    type="checkbox"
                                    name="reviewed_fields[]"
                                    value="<?= $escape($typeField) ?>"
                                    <?= in_array($typeField, $reviewedFields, true) ? 'checked' : '' ?>
                                >
                                I reviewed the component name
                            </label>
                            <label class="payslip-confirm-field">
                                <input
                                    type="checkbox"
                                    name="reviewed_fields[]"
                                    value="<?= $escape($amountField) ?>"
                                    <?= in_array($amountField, $reviewedFields, true) ? 'checked' : '' ?>
                                >
                                I reviewed the component amount
                            </label>
                            <?php if (is_string($item['evidence'] ?? null)): ?>
                                <p class="field-help">Source line: <?= $escape($item['evidence']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
                <button class="button button-secondary" type="submit">Save reviewed corrections</button>
                <p class="status-message" data-payslip-review-status role="status" aria-live="polite"></p>
            </form>

            <form
                class="entry-form payslip-approval-form"
                action="/payslips/<?= $escape(rawurlencode($reviewId)) ?>/approval"
                method="post"
                data-payslip-approval-form
            >
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <label class="payslip-confirm-field">
                    <input type="checkbox" name="confirmed" value="1" required>
                    I reviewed and approve the salary values above.
                </label>
                <button class="button button-primary" type="submit">Approve and save salary</button>
                <p class="field-help">Approval saves salary and components, then clears draft extraction data. No salary is saved before approval.</p>
                <p class="status-message" data-payslip-approval-status role="status" aria-live="polite"></p>
                <p class="field-error" data-payslip-approval-error role="alert" tabindex="-1" hidden></p>
            </form>
        <?php endif; ?>

        <?php if (in_array($currentReview['source_status'] ?? null, ['temporary', 'retained', 'delete_pending'], true)): ?>
            <form
                class="payslip-source-delete-form"
                action="/payslips/<?= $escape(rawurlencode((string) $reviewId)) ?>/source"
                method="post"
                data-payslip-source-delete-form
            >
                <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
                <button class="button button-secondary" type="submit">Delete original and source evidence now</button>
                <p class="status-message" data-payslip-source-status role="status" aria-live="polite"></p>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
