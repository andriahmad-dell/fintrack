<?php

declare(strict_types=1);

use FinTrack\Domain\Finance\Money;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$begin = static function (string $action, string $csrfToken, string $method = 'POST') use ($escape): void {
    ?>
    <form class="entry-form" action="<?= $escape($action) ?>" method="post" data-rental-form data-http-method="<?= $escape($method) ?>"<?php if (str_ends_with($action, '/cancel') || str_ends_with($action, '/archive')): ?> data-confirm="Continue? History will be retained."<?php endif; ?>>
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p class="field-error" role="alert" data-rental-error tabindex="-1" hidden></p>
    <?php
};
$finish = static function (string $label) use ($escape): void {
    ?>
        <button class="button button-primary" type="submit"><?= $escape($label) ?></button>
        <p class="status-message" role="status" aria-live="polite" tabindex="-1"></p>
    </form>
    <?php
};
$accountSelect = static function (array $accounts) use ($escape): void {
    ?>
    <div class="form-field">
        <label>Account for a new movement
            <select name="account_choice">
                <option value="">Choose if creating a movement</option>
                <option value="unallocated">Explicitly unallocated</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= $escape((string) $account['id']) ?>"><?= $escape((string) $account['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <p class="field-help">Unallocated movements do not change an account balance. Leave blank when linking an existing movement.</p>
    </div>
    <?php
};
?>
<section class="card" aria-labelledby="rental-summary-heading">
    <h2 id="rental-summary-heading">Rental cash flow</h2>
    <p class="status-message" role="status" aria-live="polite" data-rental-success tabindex="-1"></p>
    <form class="month-filter" method="get" action="/rentals">
        <div class="form-field"><label>From <input type="date" name="start_date" value="<?= $escape($start) ?>" required></label></div>
        <div class="form-field"><label>To <input type="date" name="end_date" value="<?= $escape($end) ?>" required></label></div>
        <button class="button button-secondary" type="submit">Review period</button>
    </form>
    <p>Deposits are liabilities and are not rental income.</p>
    <dl class="summary-list">
        <div><dt>Rent received</dt><dd><?= $escape($report['combined']['rent_received']) ?></dd></div>
        <div><dt>Costs</dt><dd><?= $escape($report['combined']['costs']) ?></dd></div>
        <div><dt>Net cash flow</dt><dd><?= $escape($report['combined']['net_cash_flow']) ?></dd></div>
        <div><dt>Outstanding rent</dt><dd><?= $escape($report['combined']['rent_outstanding']) ?></dd></div>
        <div><dt>Deposits held</dt><dd><?= $escape($report['combined']['deposits_held']) ?></dd></div>
    </dl>
</section>

<div class="content-grid">
    <section class="card">
        <h2>Add a property</h2>
        <?php $begin('/rentals/properties', $csrfToken); ?>
        <div class="form-field"><label>Property type <select name="property_type" required><option value="">Choose</option><option value="house">House</option><option value="apartment">Apartment</option></select></label></div>
        <div class="form-field"><label>Name <input name="name" maxlength="120" required></label></div>
        <div class="form-field"><label>Occupancy <select name="occupancy_status" required><option value="vacant">Vacant</option><option value="occupied">Occupied</option></select></label></div>
        <div class="form-field"><label>Property notes <textarea name="notes"></textarea></label></div>
        <?php $finish('Save property'); ?>
    </section>
    <section class="card">
        <h2>Add a tenant alias</h2>
        <p>Use a non-identifying alias only; do not enter contact details.</p>
        <?php $begin('/rentals/tenants', $csrfToken); ?>
        <div class="form-field"><label>Alias (optional) <input name="alias" maxlength="120"></label></div>
        <?php $finish('Save tenant'); ?>
        <?php foreach ($data['tenants'] as $tenant): ?>
            <?php $begin('/rentals/tenants/' . rawurlencode((string) $tenant['id']) . '/alias', $csrfToken, 'DELETE'); ?>
            <p>Tenant <?= $escape((string) $tenant['id']) ?>: <?= $escape((string) ($tenant['alias'] ?? 'Alias removed')) ?></p>
            <?php $finish('Remove alias'); ?>
        <?php endforeach; ?>
    </section>
</div>

<?php foreach ($data['properties'] as $property): ?>
    <?php
    $propertyId = (string) $property['id'];
    $prefix = '/rentals/' . rawurlencode($propertyId);
    $propertyLeases = array_values(array_filter($data['leases'], static fn (array $row): bool => (string) $row['property_id'] === $propertyId));
    $propertyCharges = array_values(array_filter($data['charges'], static fn (array $row): bool => (string) $row['property_id'] === $propertyId));
    $propertyDeposits = array_values(array_filter($data['deposits'], static fn (array $row): bool => (string) $row['property_id'] === $propertyId));
    $hasOpenObligations = false;
    foreach ($propertyLeases as $lease) {
        if (strtolower((string) $lease['status']) === 'active' && ($lease['end_date'] === null || $lease['end_date'] >= date('Y-m-d'))) {
            $hasOpenObligations = true;
        }
    }
    foreach ($propertyCharges as $charge) {
        if ($charge['status'] !== 'cancelled'
            && (!isset($charge['paid_amount']) || str_starts_with((string) Money::fromIdr((string) $charge['paid_amount'])->subtract(Money::fromIdr((string) $charge['amount_due'])), '-'))) {
            $hasOpenObligations = true;
        }
    }
    foreach ($propertyDeposits as $deposit) {
        if (!in_array($deposit['status'], ['refunded', 'cancelled'], true)) {
            $hasOpenObligations = true;
        }
    }
    foreach ($data['costs'] as $cost) {
        if ($cost['record_status'] !== 'active' || $cost['paid_date'] !== null) {
            continue;
        }
        if ((string) $cost['property_id'] === $propertyId) {
            $hasOpenObligations = true;
        }
        foreach ($data['allocations'] as $allocation) {
            if ((string) $allocation['property_id'] === $propertyId && (string) $allocation['cost_id'] === (string) $cost['id']) {
                $hasOpenObligations = true;
            }
        }
    }
    $summary = $report['properties'][$propertyId];
    $chargeSummaries = [];
    foreach ($summary['charges'] as $chargeSummary) {
        $chargeSummaries[$chargeSummary['id']] = $chargeSummary;
    }
    $leaseSelect = static function (array $leases) use ($escape): void {
        ?>
        <div class="form-field"><label>Lease <select name="lease_id" required><option value="">Choose a lease</option>
        <?php foreach ($leases as $lease): ?>
            <option value="<?= $escape((string) $lease['id']) ?>">Lease <?= $escape((string) $lease['id']) ?>: <?= $escape((string) $lease['start_date']) ?> to <?= $escape((string) ($lease['end_date'] ?? 'ongoing')) ?></option>
        <?php endforeach; ?>
        </select></label></div>
        <?php
    };
    ?>
    <section class="card">
        <h2><?= $escape((string) $property['name']) ?> (<?= $escape((string) $property['property_type']) ?>)</h2>
        <p>Occupancy: <?= $escape((string) $property['occupancy_status']) ?></p>
        <?php if (($property['archival_status'] ?? 'active') === 'active' && !$hasOpenObligations): ?>
        <?php $begin('/rentals/properties/' . rawurlencode($propertyId) . '/archive', $csrfToken); ?>
        <p class="field-help">Clear active leases and unresolved obligations before archiving.</p>
        <?php $finish('Archive property'); ?>
        <?php endif; ?>
        <dl class="summary-list">
            <div><dt>Rent due in period</dt><dd><?= $escape($summary['rent_due']) ?></dd></div>
            <div><dt>Rent received</dt><dd><?= $escape($summary['rent_received']) ?></dd></div>
            <div><dt>Outstanding rent</dt><dd><?= $escape($summary['rent_outstanding']) ?></dd></div>
            <div><dt>Deposits held</dt><dd><?= $escape($summary['deposits_held']) ?></dd></div>
            <div><dt>Costs</dt><dd><?= $escape($summary['costs']) ?></dd></div>
            <div><dt>Net cash flow</dt><dd><?= $escape($summary['net_cash_flow']) ?></dd></div>
        </dl>
        <details>
            <summary>Update property and occupancy</summary>
            <?php $begin('/rentals/properties/' . rawurlencode($propertyId), $csrfToken, 'PATCH'); ?>
            <div class="form-field"><label>Name <input name="name" maxlength="120" value="<?= $escape((string) $property['name']) ?>" required></label></div>
            <div class="form-field"><label>Occupancy <select name="occupancy_status">
                <option value="vacant" <?= $property['occupancy_status'] === 'vacant' ? 'selected' : '' ?>>Vacant</option>
                <option value="occupied" <?= $property['occupancy_status'] === 'occupied' ? 'selected' : '' ?>>Occupied</option>
            </select></label></div>
            <div class="form-field"><label>Property notes <textarea name="notes"><?= $escape((string) ($property['notes'] ?? '')) ?></textarea></label></div>
            <?php $finish('Update property'); ?>
        </details>
        <h3>Lease and vacancy history</h3>
        <ul>
            <?php foreach ($propertyLeases as $lease): ?>
                <li>Lease <?= $escape((string) $lease['id']) ?>: <?= $escape((string) $lease['start_date']) ?> to <?= $escape((string) ($lease['end_date'] ?? 'ongoing')) ?>, <?= $escape((string) $lease['status']) ?></li>
            <?php endforeach; ?>
            <?php foreach ($data['vacancies'] as $vacancy): ?>
                <?php if ((string) $vacancy['property_id'] === $propertyId): ?>
                    <li>Vacant <?= $escape((string) $vacancy['start_date']) ?> to <?= $escape((string) ($vacancy['end_date'] ?? 'ongoing')) ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </section>
    <div class="content-grid">
        <section class="card">
            <h3>Add or update lease</h3>
            <?php $begin($prefix . '/leases', $csrfToken); ?>
            <div class="form-field"><label>Existing lease ID to update (optional) <input name="lease_id" inputmode="numeric"></label></div>
            <div class="form-field"><label>Tenant <select name="tenant_id" required><option value="">Choose a tenant</option>
                <?php foreach ($data['tenants'] as $tenant): ?><option value="<?= $escape((string) $tenant['id']) ?>"><?= $escape((string) ($tenant['alias'] ?? ('Tenant ' . $tenant['id']))) ?></option><?php endforeach; ?>
            </select></label></div>
            <div class="form-field"><label>Start date <input type="date" name="start_date" required></label></div>
            <div class="form-field"><label>End date (optional) <input type="date" name="end_date"></label></div>
            <div class="form-field"><label>Rent amount (IDR) <input name="rent_amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
            <div class="form-field"><label>Payment frequency <input name="payment_frequency" value="monthly" maxlength="32" required></label></div>
            <div class="form-field"><label>Lease status <select name="status"><option value="active">Active</option><option value="ended">Ended</option><option value="inactive">Inactive</option></select></label></div>
            <div class="form-field"><label>Lease notes <textarea name="notes"></textarea></label></div>
            <?php $finish('Save lease'); ?>
        </section>
        <section class="card">
            <h3>Record vacancy</h3>
            <?php $begin($prefix . '/vacancies', $csrfToken); ?>
            <div class="form-field"><label>Start date <input type="date" name="start_date" required></label></div>
            <div class="form-field"><label>End date (optional) <input type="date" name="end_date"></label></div>
            <?php $finish('Save vacancy'); ?>
        </section>
        <section class="card">
            <h3>Record rent due</h3>
            <?php $begin($prefix . '/charges', $csrfToken);
    $leaseSelect($propertyLeases); ?>
            <div class="form-field"><label>Due date <input type="date" name="due_date" required></label></div>
            <div class="form-field"><label>Amount due (IDR) <input name="amount_due" inputmode="numeric" pattern="[0-9]+" required></label></div>
            <?php $finish('Save rent due'); ?>
            <?php foreach ($propertyCharges as $charge): ?>
                <h4>Charge <?= $escape((string) $charge['id']) ?>, due <?= $escape((string) $charge['due_date']) ?></h4>
                <?php $chargeSummary = $chargeSummaries[(string) $charge['id']]; ?>
                <p>Due: <?= $escape($chargeSummary['amount_due']) ?>; paid by <?= $escape($end) ?>: <?= $escape($chargeSummary['paid_amount']) ?>;
                    outstanding: <?= $escape($chargeSummary['outstanding_amount']) ?>; status: <?= $escape($chargeSummary['status']) ?>.</p>
                <ul>
                    <?php foreach ($data['payments'] as $payment): ?>
                        <?php if ((string) $payment['property_id'] === $propertyId && (string) $payment['charge_id'] === (string) $charge['id']): ?>
                            <li>Received <?= $escape((string) $payment['amount']) ?> on <?= $escape((string) $payment['movement_date']) ?><?php if ($payment['account_id'] === null): ?> - Unallocated<?php endif; ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
                <?php
                $hasPayment = array_filter($data['payments'], static fn (array $payment): bool => (string) $payment['property_id'] === $propertyId && (string) $payment['charge_id'] === (string) $charge['id']) !== [];
                ?>
                <?php if (($property['archival_status'] ?? 'active') === 'active' && $charge['status'] !== 'cancelled'
                    && (string) ($charge['paid_amount'] ?? '0') === '0' && !$hasPayment
                    && ($charge['paid_date'] ?? null) === null && ($charge['income_record_id'] ?? null) === null
                    && ($charge['transaction_id'] ?? null) === null): ?>
                <details><summary>Correct charge</summary>
                    <?php $begin($prefix . '/charges/' . rawurlencode((string) $charge['id']), $csrfToken, 'PUT'); ?>
                    <div class="form-field"><label>Due date <input type="date" name="due_date" value="<?= $escape((string) $charge['due_date']) ?>" required></label></div>
                    <div class="form-field"><label>Amount due (IDR) <input name="amount_due" value="<?= $escape((string) $charge['amount_due']) ?>" inputmode="numeric" required></label></div>
                    <?php $finish('Save charge correction'); ?>
                </details>
                <?php $begin($prefix . '/charges/' . rawurlencode((string) $charge['id']) . '/cancel', $csrfToken); ?>
                <?php $finish('Cancel charge'); ?>
                <?php endif; ?>
                <?php if ($charge['status'] !== 'cancelled'): ?>
                <?php $begin($prefix . '/charges/' . rawurlencode((string) $charge['id']) . '/payments', $csrfToken); ?>
                <div class="form-field"><label>Payment amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
                <div class="form-field"><label>Received date <input type="date" name="received_date" required></label></div>
                <div class="form-field"><label>Existing income ID (optional) <input name="income_record_id" inputmode="numeric"></label></div>
                <div class="form-field"><label>Existing transaction ID (optional) <input name="transaction_id" inputmode="numeric"></label></div>
                <?php $accountSelect($accounts);
                    $finish('Save rent payment'); ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
        <section class="card">
            <h3>Record deposit</h3>
            <?php $begin($prefix . '/deposits', $csrfToken);
    $leaseSelect($propertyLeases); ?>
            <div class="form-field"><label>Deposit amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
            <div class="form-field"><label>Deposit notes <textarea name="notes"></textarea></label></div>
            <?php $finish('Save deposit'); ?>
            <?php foreach ($propertyDeposits as $deposit): ?>
                <h4>Deposit <?= $escape((string) $deposit['id']) ?>: <?= $escape((string) $deposit['amount']) ?><?= $deposit['status'] === 'cancelled' ? ' (cancelled)' : '' ?></h4>
                <ul>
                    <?php foreach ($data['deposit_movements'] as $movement): ?>
                        <?php if ((string) $movement['property_id'] === $propertyId && (string) $movement['deposit_id'] === (string) $deposit['id']): ?>
                            <li><?= $escape((string) $movement['kind']) ?>: <?= $escape((string) $movement['amount']) ?> on <?= $escape((string) $movement['movement_date']) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
                <?php
                $hasDepositMovement = array_filter($data['deposit_movements'], static fn (array $movement): bool => (string) $movement['property_id'] === $propertyId && (string) $movement['deposit_id'] === (string) $deposit['id']) !== [];
                ?>
                <?php if (($property['archival_status'] ?? 'active') === 'active' && $deposit['status'] === 'pending'
                    && !$hasDepositMovement && ($deposit['received_date'] ?? null) === null
                    && ($deposit['refunded_date'] ?? null) === null && (string) ($deposit['refunded_amount'] ?? '0') === '0'
                    && ($deposit['transaction_id'] ?? null) === null): ?>
                <details><summary>Correct deposit</summary>
                    <?php $begin($prefix . '/deposits/' . rawurlencode((string) $deposit['id']), $csrfToken, 'PUT'); ?>
                    <div class="form-field"><label>Amount (IDR) <input name="amount" value="<?= $escape((string) $deposit['amount']) ?>" inputmode="numeric" required></label></div>
                    <div class="form-field"><label>Notes <textarea name="notes"><?= $escape((string) ($deposit['notes'] ?? '')) ?></textarea></label></div>
                    <?php $finish('Save deposit correction'); ?>
                </details>
                <?php $begin($prefix . '/deposits/' . rawurlencode((string) $deposit['id']) . '/cancel', $csrfToken); ?>
                <?php $finish('Cancel deposit'); ?>
                <?php endif; ?>
                <?php if ($deposit['status'] !== 'cancelled'): ?>
                <?php $begin($prefix . '/deposits/' . rawurlencode((string) $deposit['id']) . '/movements', $csrfToken); ?>
                <div class="form-field"><label>Movement <select name="direction"><option value="receipt">Receipt</option><option value="refund">Refund</option></select></label></div>
                <div class="form-field"><label>Amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
                <div class="form-field"><label>Date <input type="date" name="date" required></label></div>
                <div class="form-field"><label>Existing liability transaction ID (optional) <input name="transaction_id" inputmode="numeric"></label></div>
                <?php $accountSelect($accounts);
                    $finish('Save deposit movement'); ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
        <section class="card">
            <h3>Record operating cost</h3>
            <h4>Cost history</h4>
            <ul>
                <?php foreach ($data['costs'] as $cost): ?>
                    <?php
                        $costAllocations = array_values(array_filter($data['allocations'], static fn (array $row): bool => (string) $row['cost_id'] === (string) $cost['id']));
                    $share = $costAllocations === [] && (string) $cost['property_id'] === $propertyId ? (string) $cost['amount'] : null;
                    foreach ($costAllocations as $allocation) {
                        if ((string) $allocation['property_id'] === $propertyId) {
                            $share = (string) $allocation['amount'];
                        }
                    }
                    ?>
                    <?php if ($share !== null): ?>
                        <li><?= $escape((string) $cost['category']) ?>: <?= $escape($share) ?>, incurred <?= $escape((string) $cost['incurred_date']) ?>, <?= $cost['record_status'] === 'cancelled' ? 'cancelled' : ($cost['paid_date'] === null ? 'unpaid' : 'paid ' . $escape((string) $cost['paid_date'])) ?></li>
                        <?php if (($property['archival_status'] ?? 'active') === 'active' && (string) $cost['property_id'] === $propertyId
                            && $cost['record_status'] === 'active' && $cost['paid_date'] === null && $costAllocations === []
                            && ($cost['movement_id'] ?? null) === null && ($cost['transaction_id'] ?? null) === null && ($cost['bill_id'] ?? null) === null): ?>
                        <li>
                            <details><summary>Correct cost</summary>
                                <?php $begin($prefix . '/costs/' . rawurlencode((string) $cost['id']), $csrfToken, 'PUT'); ?>
                                <div class="form-field"><label>Category <input name="category" value="<?= $escape((string) $cost['category']) ?>" maxlength="100" required></label></div>
                                <div class="form-field"><label>Amount (IDR) <input name="amount" value="<?= $escape((string) $cost['amount']) ?>" inputmode="numeric" required></label></div>
                                <div class="form-field"><label>Incurred date <input type="date" name="incurred_date" value="<?= $escape((string) $cost['incurred_date']) ?>" required></label></div>
                                <div class="form-field"><label>Notes <textarea name="notes"><?= $escape((string) ($cost['notes'] ?? '')) ?></textarea></label></div>
                                <?php $finish('Save cost correction'); ?>
                            </details>
                            <?php $begin($prefix . '/costs/' . rawurlencode((string) $cost['id']) . '/cancel', $csrfToken); ?>
                            <?php $finish('Cancel cost'); ?>
                        </li>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <?php $begin($prefix . '/costs', $csrfToken); ?>
            <div class="form-field"><label>Category <input name="category" maxlength="100" required></label></div>
            <div class="form-field"><label>Amount (IDR) <input name="amount" inputmode="numeric" pattern="[0-9]+" required></label></div>
            <div class="form-field"><label>Incurred date <input type="date" name="incurred_date" required></label></div>
            <div class="form-field"><label>Paid date (optional) <input type="date" name="paid_date"></label></div>
            <div class="form-field"><label>Existing expense transaction ID (optional) <input name="transaction_id" inputmode="numeric"></label></div>
            <div class="form-field"><label>Existing bill ID (optional) <input name="bill_id" inputmode="numeric"></label></div>
            <fieldset><legend>Shared cost allocations (optional)</legend>
                <?php foreach ($data['properties'] as $allocationProperty): ?>
                    <div class="form-field"><label><?= $escape((string) $allocationProperty['name']) ?> share (IDR)
                        <input name="allocation_<?= $escape((string) $allocationProperty['id']) ?>" data-allocation-property="<?= $escape((string) $allocationProperty['id']) ?>" inputmode="numeric" pattern="[0-9]+">
                    </label></div>
                <?php endforeach; ?>
                <p class="field-help">Unallocated cost shares are outside rentals. Leave all shares empty for a cost belonging entirely to this property.</p>
            </fieldset>
            <?php $accountSelect($accounts); ?>
            <div class="form-field"><label>Cost notes <textarea name="notes"></textarea></label></div>
            <?php $finish('Save cost'); ?>
        </section>
    </div>
<?php endforeach; ?>
