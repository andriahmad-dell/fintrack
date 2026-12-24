<?php

declare(strict_types=1);
?>
<div class="content-grid">
    <section class="card" aria-labelledby="entry-heading">
        <p class="eyebrow">Synthetic preview</p>
        <h2 id="entry-heading">Record an activity</h2>
        <form class="entry-form" action="#" method="get">
            <div class="form-field">
                <label for="description">Description</label>
                <input id="description" name="description" type="text" required>
                <p class="field-help" id="description-help">A short name for this sample.</p>
            </div>
            <div class="form-field">
                <label for="amount">Amount (IDR)</label>
                <input
                    id="amount"
                    name="amount"
                    type="text"
                    inputmode="numeric"
                    value="1.5"
                    aria-invalid="true"
                    aria-describedby="amount-help amount-error"
                    required
                >
                <p class="field-help" id="amount-help">Use whole rupiah.</p>
                <p class="field-error" id="amount-error" role="alert">
                    <span class="error-prefix">Error:</span> Enter a whole-rupiah amount.
                </p>
            </div>
            <button class="button button-primary" type="button" data-preview-action>
                Review sample
            </button>
            <p class="status-message" id="preview-status" role="status" aria-live="polite">
                Preview only. No information is saved.
            </p>
        </form>
    </section>
    <section class="card" aria-labelledby="review-heading">
        <p class="eyebrow">Review</p>
        <h2 id="review-heading">Sample activity</h2>
        <dl class="summary-list">
            <div><dt>Type</dt><dd>Expense</dd></div>
            <div><dt>State</dt><dd>Needs review</dd></div>
            <div><dt>Amount</dt><dd>Not approved</dd></div>
        </dl>
    </section>
</div>
