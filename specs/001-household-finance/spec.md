# Feature Specification: FinTrack Household Finance

**Feature Branch**: `[001-household-finance]`

**Created**: 2026-12-14

**Status**: Draft

**Input**: User description: "Specify FinTrack, a private personal-finance and household-budget application for one person managing household finances in Indonesia."

## Clarifications

### Session 2026-12-14

- Q: Which zakat assumptions must be configured before an estimate can be
  generated? → A: Use 2.5% of monthly take-home salary, 5% of rental income,
  and let the user enter a custom percentage for other income; all values remain
  configurable and the estimate remains non-authoritative.
- Q: When should a balance snapshot be marked for review? → A: Use exact
  reconciliation; any difference between the snapshot and underlying records
  must remain visible for review.
- Q: What application form should the first release use? → A: Assume a
  responsive web application, not native iOS or Android.

### Session 2026-12-18

- Q: For v1, should tenants be represented only by an optional non-identifying
  alias, with no contact details or free-text notes, and when/how should that
  alias be removed or anonymized? → A: Store only an optional alias. On user
  request, clear/anonymize it while retaining non-identifying lease and
  financial history; set no automatic retention period.
- Q: How should v1 record vacancy-period dates and handle a vacancy that
  overlaps an active lease? → A: Start and supplied end dates are inclusive;
  end date may be empty for an ongoing vacancy; reject a period that overlaps
  an active lease.
- Q: Which v1 profile-photo upload limits and bank/wallet identifier format
  should FinTrack enforce? → A: Accept JPEG, PNG, or WebP up to 5 MiB; collect
  only a non-identifying label or masked suffix, never a full identifier.
- Q: What password rules and session invalidation behavior should v1 use after
  a password change? → A: Require at least 12 characters with no composition
  rules, current-password re-authentication, and matching confirmation; then
  invalidate all sessions, including the current session.
- Q: Should goal progress be stored as dated, owner-scoped entries linked to a
  goal, with an optional link to an existing transaction but no new cash
  movement? → A: Yes; store a dated owner-scoped entry with an IDR amount and
  optional same-owner transaction reference, without creating or changing a
  cash movement.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Create a Monthly Household Budget (Priority: P1)

The user creates a monthly budget with named line items, assigns categories,
and records planned amounts separately from actual spending.

**Why this priority**: A monthly budget is the primary workflow and establishes
the reporting period for the rest of the application.

**Independent Test**: Create a budget for a month, add planned and actual
values, and verify that the budget remains unchanged when actual values change.

**Acceptance Scenarios**:

1. **Given** no budget exists for a selected month, **When** the user creates a
   budget and adds line items with planned IDR amounts and categories, **Then**
   the application saves the month, categories, and planned amounts.
2. **Given** a monthly budget exists, **When** the user records actual spending,
   **Then** the application shows planned, actual, and variance values without
   changing the planned amount.
3. **Given** a budget has a zero planned amount, **When** the user records an
   actual amount, **Then** the application shows the actual amount and variance
   without rejecting the record.
4. **Given** a budget exists, **When** the user revisits a prior month, **Then**
   the saved budget and actual values remain available for that month.

---

### User Story 2 - Record and Settle a Bill (Priority: P1)

The user records recurring and one-time bills, tracks unpaid or overdue items,
and settles them in the month when payment occurs.

**Why this priority**: Bills are the most frequent household workflow and must
remain distinguishable from budget planning.

**Independent Test**: Create a recurring bill, leave it unpaid, then settle it
in a later month and verify both the due-period and payment-period results.

**Acceptance Scenarios**:

1. **Given** a recurring bill is configured, **When** the user records a due
   date, status, category, and optional notes, **Then** the application saves
   the bill without requiring a paid date or actual amount.
2. **Given** an unpaid bill is past its due date, **When** the user views the
   month, **Then** the bill is identified as overdue or unpaid.
3. **Given** a bill due in one month is paid in a later month, **When** the user
   settles it, **Then** the application preserves the due month and payment
   month and reports the payment in the payment month.
4. **Given** a recurring bill has prior history, **When** the user marks it
   changed, paused, or no longer active, **Then** prior-month records remain
   available and future occurrences follow the selected status.
5. **Given** a bill is settled, **When** the user enters an actual amount,
   payment method/account, paid date, and notes, **Then** the application
   records the settlement and links it to the bill when applicable.
6. **Given** a recurring bill series is active, **When** the user approves its
   next occurrence, **Then** one dated Bill occurrence is created; no
   background scheduler creates occurrences without approval. V1 supports
   monthly, quarterly, and yearly schedules.
7. **Given** an occurrence's target month lacks the schedule's anchor day,
   **When** the occurrence is approved, **Then** its due date is clamped to the
   target month's last day while later occurrences retain the original anchor
   day.

---

### User Story 3 - Enter Variable Salary Details (Priority: P1)

The user records a monthly salary with available components and identifies
any mismatch between component totals and take-home pay.

**Why this priority**: Salary is a primary income source and the sample
workflow contains variable components.

**Independent Test**: Enter a salary with variable components and take-home pay,
then verify component preservation and mismatch review.

**Acceptance Scenarios**:

1. **Given** a pay period is selected, **When** the user enters a salary with
   available components, **Then** the application saves only the components
   supplied and preserves their meaning.
2. **Given** component values and take-home pay are both entered, **When** their
   calculated relationship does not match, **Then** the application flags the
   mismatch for review without changing either value. The comparison uses the
   signed sum of supplied non-take-home components against the salary summary
   amount; component amounts are never changed to force a match.
3. **Given** a salary has zero or variable pay, **When** the user enters zero,
   positive, or negative adjustment components where supported, **Then** the
   application saves the values and explains any validation restriction.
4. **Given** a salary record exists, **When** the user adds optional pay-period,
   received-date, source, fiscal metadata, or notes, **Then** the application
   preserves the supplied metadata without requiring an employer-specific
   fiscal calendar.
5. **Given** a salary summary exists, **When** the user opens its component
   detail, **Then** the application shows the link between the summary and its
   component records.

---

### User Story 4 - Record Other Income (Priority: P1)

The user records rental income and other user-defined income sources with
period, received date, source, and optional notes.

**Why this priority**: Other income affects cash flow and zakat-estimate
inputs, but must remain separate from salary.

**Independent Test**: Add rental and custom income records, then verify their
source, period, and received date in monthly and annual reports.

**Acceptance Scenarios**:

1. **Given** the user selects another income source, **When** the user enters
   amount, period, received date, source, and notes, **Then** the application
   saves the record as income distinct from salary.
2. **Given** the user needs a new source, **When** the user defines a source
   name, **Then** the application allows that source to be selected later.
3. **Given** income is received in a later month than its earning period,
   **When** the user saves it, **Then** the application preserves both period
   and received date and identifies the reporting basis used.

---

### User Story 5 - Reconcile Accounts and Balance Snapshots (Priority: P1)

The user defines accounts, records opening/current balances, and compares
dated snapshots without double counting transfers or card payments.

**Why this priority**: Account reconciliation is essential for accurate
balances and prevents misleading cash-flow totals.

**Independent Test**: Create multiple accounts, add snapshots, and verify that
transfers and card payments are shown as movements rather than new expenses.

**Acceptance Scenarios**:

1. **Given** the user defines bank, cash, or card accounts, **When** the user
   enters opening or current balances, **Then** the application stores the
   account and balance with its date.
2. **Given** multiple dated snapshots exist for an account, **When** the user
   reviews them, **Then** the application shows each snapshot and its date
   without replacing prior snapshots.
3. **Given** an account transfer is recorded, **When** the user reviews cash
   flow, **Then** the transfer is shown as a movement between accounts and not
   as income or expense.
4. **Given** a card payment and its underlying purchases are both recorded,
   **When** the user reviews the period, **Then** the application avoids
   counting the card payment as another expense.
5. **Given** a snapshot does not reconcile to the underlying records,
   **When** the user reviews it, **Then** the application identifies the
   difference and leaves the snapshot unchanged for investigation.
6. **Given** the user manages multiple bank accounts or digital wallets,
   **When** the user adds or edits an account, **Then** the application stores
   only a safe masked identifier and never accepts or retains a banking
   password, PIN, or full payment credential.
7. **Given** a bank account or digital wallet is saved, **When** the user views
   it, **Then** the application shows the provider/account name and masked
   identifier without exposing the full identifier.

---

### User Story 6 - Review Dashboard and Reports (Priority: P1)

The user reviews monthly, ranged, and annual reports with explicit reporting
periods and drill-down to underlying records.

**Why this priority**: Reports must turn saved records into understandable
household-finance decisions.

**Independent Test**: Create records across months, select a period, and verify
that every displayed total has an explicit basis and can be drilled down.

**Acceptance Scenarios**:

1. **Given** records exist for a selected month, **When** the user opens the
   dashboard, **Then** the application shows income, actual spending,
   budget-versus-actual, net cash flow, category spending, snapshots, goals,
   and estimated versus paid contributions.
2. **Given** a report is displayed, **When** the user examines a total, **Then**
   the application identifies whether the period uses due date, payment date,
   earning period, received date, or snapshot date.
3. **Given** a chart or total is shown, **When** the user drills into it,
   **Then** the application lists the underlying saved records.
4. **Given** multiple months exist, **When** the user compares periods or views
   an annual summary, **Then** the application presents consistent totals and
   period labels.
5. **Given** planned and actual amounts differ, **When** the user reviews the
   report, **Then** planned amounts are distinguishable from cash that moved.
6. **Given** the canonical database has historical records established before
   launch, **When** the user opens a dashboard without any source workbook
   present, **Then** the application reads the persisted records using the same
   domain model as live activity.
7. **Given** the user reviews a seeded historical account, **When** the
   dashboard shows its balance, **Then** the account uses its confirmed
   cutover-date opening balance and only posted transactions strictly after
   cutover change that balance.

For the report implementation phase, reportable sources are limited to
canonical records already implemented. Goals, contributions, rentals, and
consumption remain required report sections when their source stories are
implemented; their absence in an earlier checkpoint does not satisfy the
complete dashboard acceptance criteria. Since the current bill record does not
store an expected due amount, due-date bill results show a count rather than an
invented monetary total.

---

### User Story 7 - Create and Track a Financial Goal (Priority: P2)

The user creates, edits, archives, and tracks goals with target amounts,
target dates, and progress entries.

**Why this priority**: Goal tracking is valuable but depends on core income,
expense, and account records.

**Independent Test**: Create a goal, add contributions, and verify progress,
remaining amount, and archive behavior.

**Acceptance Scenarios**:

1. **Given** the user creates a goal, **When** the user enters a target amount,
   target date, and name, **Then** the application saves the goal.
2. **Given** a goal exists, **When** the user records a dated progress entry
   with an IDR amount and an optional link to an existing ledger transaction,
   **Then** the application updates progress and remaining amount without
   changing the target or creating another cash movement.
3. **Given** a goal is no longer active, **When** the user archives it, **Then**
   its history remains available and it is excluded from active goal views.
   Archived goals cannot be edited or receive new progress; existing progress
   corrections and deletions remain available under their existing rules.

---

### User Story 8 - Configure and Review a Zakat Estimate (Priority: P2)

The user selects eligible income sources and assumptions, reviews the estimate,
and keeps the estimate separate from actual contributions.

**Why this priority**: Zakat estimates are requested but must remain
configurable and non-authoritative.

**Independent Test**: Configure a source and rate, generate an estimate, and
verify that inputs, assumptions, formula, period, and result are visible.

**Acceptance Scenarios**:

1. **Given** no rate or source is selected, **When** the user tries to generate
   an estimate, **Then** the application prevents calculation and explains the
   missing selection.
2. **Given** salary and other income sources are available, **When** the user
   selects eligible sources, **Then** the application uses only the selected
   sources for the estimate.
3. **Given** an estimate is generated, **When** the user reviews it, **Then**
   the application shows inputs, period, source breakdown, assumptions,
   formula, result, and prior payments applied.
4. **Given** the user changes a rate, threshold, deduction, timing, or eligible
   source, **When** the estimate is recalculated, **Then** the application
   preserves the prior estimate or clearly identifies the changed assumption.
5. **Given** an estimate exists, **When** the user reviews it, **Then** the
   application labels it as an estimate for review and not a religious ruling,
   official advice, or determination of what is owed.

---

### User Story 9 - Record a Contribution and Correct Records (Priority: P2)

The user records actual zakat or other giving separately from estimates and
can correct or delete an owned record.

**Why this priority**: Actual contributions must not be confused with estimates,
and user control is required for sensitive financial data.

**Independent Test**: Record a contribution, verify estimate-versus-paid
values, then correct and delete a record while preserving audit clarity.

**Acceptance Scenarios**:

1. **Given** the user records a contribution, **When** the user enters amount,
   date, category, account/payment method, and notes, **Then** the application
   saves it as an actual contribution rather than an estimate.
2. **Given** an estimate exists, **When** actual contributions are applied,
   **Then** the application shows estimated, paid, and remaining amounts
   separately.
3. **Given** the user records infaq, sadaqah, or waqf, **When** the user views
   giving, **Then** the application keeps these categories distinct from an
   unpaid zakat estimate.
4. **Given** the user owns a record, **When** the user corrects a value,
   **Then** the application saves the correction and explains any changed
   financial effect.
5. **Given** the user owns a record, **When** the user deletes it, **Then** the
   application removes it from active reports and confirms the deletion
   without exposing another user's data.

---

### User Story 10 - Use a Polished, Responsive Branded Interface (Priority: P1)

The user can enter and review finances from a phone or desktop through a
consistent branded interface that preserves the existing CSS/JavaScript stack
where practical.

**Why this priority**: A polished, usable interface is required for frequent
household entry and review, and responsive behavior is a first-release
acceptance requirement.

**Independent Test**: Run representative data-entry and review flows at phone
and desktop viewport sizes and verify layout, touch targets, keyboard access,
and brand consistency.

**Acceptance Scenarios**:

1. **Given** the user opens FinTrack on a phone, **When** the user enters a
   budget, bill, income, account, or goal, **Then** controls remain visible,
   touch-friendly, and usable without horizontal page scrolling.
2. **Given** the user opens FinTrack on a desktop, **When** the user reviews
   reports or enters data, **Then** the layout uses the available width clearly
   without excessive whitespace or truncated values.
3. **Given** the user navigates by keyboard, **When** focus moves through a
   form or dialog, **Then** every control has a visible focus state, a useful
   label and a logical order, and any validation error is associated with its
   control and available to assistive technology.
4. **Given** the user uses assistive technology, **When** the user navigates a
   page, **Then** interactive controls expose an accessible name and purpose,
   and status or error feedback is perceivable without relying on color alone.
5. **Given** the user views a page, **When** the FinTrack app logo and brand
   elements are shown, **Then** the logo is available in an appropriate
   accessible format and remains usable at phone and desktop sizes.
6. **Given** existing CSS/JavaScript assets are present, **When** the interface
   is implemented, **Then** the existing stack and conventions are preserved
   where practical rather than replaced without justification.

---

### User Story 11 - Manage a Secure User Profile (Priority: P2)

The user can change or remove a profile photo and change a password through
authenticated, validated flows.

**Why this priority**: Profile controls are a frequent account-management
workflow and must protect private identity and authentication data.

**Independent Test**: Change and remove a profile photo, then change a password
with valid and invalid inputs, and verify authorization and secure file handling.

**Acceptance Scenarios**:

1. **Given** the authenticated user opens profile settings, **When** the user
   selects a JPEG, PNG, or WebP photo no larger than 5 MiB, **Then** the
   application validates, stores, and displays it without exposing it in a
   public URL or routine log.
2. **Given** the user selects an invalid or unsafe photo, **When** upload is
   attempted, **Then** the application rejects it with an understandable error
   and leaves the current photo unchanged.
3. **Given** the user removes a profile photo, **When** the removal is
   confirmed, **Then** the active photo is removed and a safe fallback is shown.
4. **Given** the user changes a password, **When** the current password and
   matching confirmation for a new password of at least 12 characters are
   valid, **Then** the application updates the password, invalidates all
   sessions including the current one, and does not expose password values in
   errors or logs. No additional composition rules apply.
5. **Given** the user enters an incorrect current password or mismatched
   confirmation, **When** change-password is submitted, **Then** the application
   rejects the request and preserves the existing password.
6. **Given** another user attempts profile or password access, **When** the
   request is made, **Then** server-side authorization prevents access or
   changes.

---

### User Story 12 - Review and Approve Future Salary from Payslips (Priority: P1)

The user can enter salary manually or provide a PDF, JPEG/JPG, or PNG payslip
for local text extraction/OCR, review and correct extracted fields and line
items, and explicitly approve only verified salary records for saving. Uploads
are limited to 10 MB per file and five pages per PDF; HEIC is deferred.

**Why this priority**: Salary changes and variable payslip layouts require a
repeatable workflow that preserves accuracy without treating extraction as
authoritative.

**Independent Test**: Submit synthetic payslips with changing layouts and line
items, review source evidence and confidence/unknown flags, correct values,
approve once and retry/concurrently approve, and verify a single salary record
persists and source retention follows the owner's choice.

**Acceptance Scenarios**:

1. **Given** the user chooses manual salary entry, **When** salary components,
   period, received date, and notes are supplied, **Then** the application
   saves them through the existing salary record workflow.
2. **Given** the user uploads a supported payslip, **When** extraction runs,
   **Then** the application reads embedded PDF text locally first and uses
   local Tesseract OCR (`eng`, `ind`) for scans/images, presenting source
   evidence, recognized fields, and line items for review.
3. **Given** a payslip has a changed layout, unfamiliar line item, or
   low-confidence, unscored, missing, unknown, or ambiguous value, **When** the
   extraction is reviewed, **Then** the application flags it for correction,
   mapping, confirmation, or exclusion. A meaningful native score below 90%
   is flagged; the application never invents a score or silently discards data.
4. **Given** extraction results are displayed, **When** the user has not
   reviewed and approved them, **Then** no salary records are saved.
5. **Given** the user corrects extracted values and explicitly approves the
   review, **When** the record is saved, **Then** only reviewed values become
   persistent salary and component records, linked atomically to the review.
6. **Given** an unapproved draft reaches its 24-hour deadline, **When** cleanup
   has not yet run, **Then** reads expose no draft data and edits/approval are
   rejected immediately. Expiry cleanup scrubs database payloads and purges
   source files; failed file removals are retried.
7. **Given** a review is approved, **When** approval commits, **Then**
   extracted text, OCR-derived database fields, and intermediates are purged
   in the approval database transaction, the approved salary and retry link
   remain, and the original is deleted by default after approval. Only explicit
   opt-in retains the original for 30 days from approval, with earlier
   owner-initiated deletion available.
8. **Given** local extraction is unavailable or fails, **When** the upload is
   processed, **Then** no salary record is saved, no network fallback occurs,
   and manual salary entry remains usable.
9. **Given** approval succeeds once, **When** the owner retries or submits a
   concurrent approval, including after the draft deadline, **Then** the same
   linked salary record is returned and no duplicate salary or components are
   created. A still-pending review at or after its deadline is never approvable.
10. **Given** the owner uses payslip routes or source controls, **When** another
    synthetic owner's review ID is supplied, **Then** access is denied and
    stored data remains unchanged.

---

### User Story 13 - Review Household Consumption and Usage (Priority: P2)

The user records and analyzes household consumption expenses for electricity,
water, phone/mobile, internet, household costs, and vehicle fuel/maintenance,
including usage units when available.

**Why this priority**: Period and usage comparisons help explain household
spending while retaining the distinction between a usage record and its
financial transaction.

**Independent Test**: Enter categorized consumption records with and without
usage units, compare periods, and verify expense totals count each underlying
payment only once.

**Acceptance Scenarios**:

1. **Given** the user records a consumption expense, **When** the user selects
   one of the supported categories and enters date, amount, and optional usage,
   **Then** the application saves the expense with its period and unit when
   supplied.
2. **Given** a consumption record has no available usage quantity, **When** it
   is saved, **Then** the expense remains valid and reports do not invent a
   quantity or unit.
3. **Given** usage records exist for multiple periods, **When** the user
   compares them, **Then** quantities are compared only when their units are
   compatible and monetary totals remain separately visible.
4. **Given** a consumption record is linked to a bill or transaction, **When**
   dashboards and reports aggregate expenses, **Then** its monetary amount is
   counted once rather than once as consumption and again as a payment.
5. **Given** the user reviews consumption analytics, **When** a period or
   category is selected, **Then** the application shows totals and underlying
   records for electricity, water, phone/mobile, internet, household costs,
   and vehicle fuel/maintenance.

---

### User Story 14 - Manage the House and Apartment Rentals (Priority: P1)

The user manages rental activity separately for one house and one apartment,
including tenants and leases, rent due and paid, deposits, vacancy, operating
costs, and net cash flow.

**Why this priority**: Rental occupancy and costs have distinct periods and
cash-flow behavior that must not be conflated with general salary or household
spending.

**Independent Test**: Configure the house and apartment, record leases, rent
due and paid, a vacancy, deposits, and costs, then verify per-property and
combined net cash flow without duplicate income or expense counting.

Rent installments and deposit receipts/refunds are separate dated movement
records, allowing each to link to its own same-owner canonical movement.
Single-link charge and deposit summary fields are populated only when exactly
one corresponding movement exists; otherwise they are null and the individual
movement links remain authoritative.
Creating a paid rent installment or operating cost without an existing
income/expense link also creates and links the corresponding canonical
income/expense records; linked movements are counted once. Deposit movements
remain liabilities, not rent income or rental net cash flow. General net cash
flow includes their receipt and refund cash movements, separately classified
from income and expenses. Reject rent payments above the
outstanding amount; advance rent is recorded against a separate charge. For
new canonical movements, the owner selects an account or explicitly leaves the
movement unallocated with a clear warning.
For a shared operating cost, the owner enters explicit amounts for each rental
property; any remainder may belong outside the rentals. The underlying expense
movement remains single and is not duplicated.

**Acceptance Scenarios**:

1. **Given** rental properties are configured, **When** the user records the
   house and apartment, **Then** each property has a separate history and
   reports do not combine their records without an explicit combined view.
2. **Given** a property has a tenant and lease, **When** lease dates, rent
   amount, and status are entered, **Then** the application preserves the lease
   period and tenant association.
3. **Given** rent becomes due or is paid late or partially, **When** the user
   records its due and payment details, **Then** due, paid, outstanding, and
   payment-period values remain separately visible.
4. **Given** a property is vacant, **When** the user records an inclusive
   vacancy start date and optional inclusive end date, **Then** the application
   preserves the vacancy period, permits an open period, rejects an end date
   before the start date or overlap with an active lease, and does not represent
   rent as received for the vacant period.
5. **Given** a tenant pays a refundable deposit, **When** it is recorded,
   **Then** it remains distinct from rental income and is not included in net
   rental income.
6. **Given** rental operating costs are recorded, **When** net cash flow is
   calculated, **Then** actual rent received less unique linked operating costs
   is shown for the selected property and period.
7. **Given** rental rent or a cost is linked to an income or expense record,
   **When** the general dashboard and rental reports are viewed, **Then** the
   underlying cash movement is counted once across the application.
8. **Given** a different user attempts to access tenants, leases, deposits, or
   rental records, **When** the request is made, **Then** server authorization
   denies it.
9. **Given** the user removes a tenant alias, **When** the removal is saved,
   **Then** the alias is cleared while non-identifying lease and financial
   history remains available, with no automatic retention period.

### Edge Cases

- An unpaid or late bill remains visible as overdue and does not become a
  paid expense.
- A bill paid in a later month is reported in the payment month while its due
  month remains preserved.
- A salary can have zero pay, variable components, or a component value that
  does not reconcile to take-home pay.
- A transfer or credit-card payment is not counted as a new expense when the
  underlying purchase is already recorded.
- A balance snapshot does not reconcile to underlying records; the difference
  remains visible and the snapshot is not silently adjusted.
- A zakat estimate has no selected rate or source and cannot be generated.
- A report period has no records, or has records using different date bases.
- A correction or deletion changes report totals and must be reflected
  consistently across views.
- A user tries to access another user's record or place private data in a
  public-facing URL or routine log.
- A profile photo is malformed, not an image, too large, or has unsafe
  metadata; it is rejected without changing the current photo.
- A password change has a missing current password, mismatched confirmation,
  or a new password shorter than 12 characters; it is rejected without
  exposing password values. After a successful change, all sessions are
  invalidated.
- A bank account or wallet identifier is incomplete, full-length, or malformed;
  it is rejected or masked before storage.
- A user attempts to submit a banking password, PIN, or full payment credential;
  the request is rejected and no credential value is retained.
- A phone layout has long account names, long category labels, or large IDR
  values; controls remain usable and values remain readable.
- A keyboard-only user reaches a form or dialog; focus stays visible and no
  control becomes unreachable.
- A private seed source row has ambiguous transfers, duplicate entries, missing
  dates, or unresolved account mappings; it is flagged for preparation review
  and is not converted into an invented or guessed ledger entry.
- Historical activity is already reflected in a confirmed cutover balance; it
  remains available as historical domain data but is not applied again to the
  post-cutover account balance.
- A private seed is rerun or its source content changes; stable source keys
  prevent duplicate rows, and conflicting content under an existing key is
  reported rather than silently overwritten.
- A seeded ledger does not reconcile to a confirmed account cutoff balance;
  the difference and unresolved rows remain visible, and no balancing entry
  is fabricated.
- A payslip contains an unreadable scan, unsupported format, changing layout,
  low-confidence/unscored value, or unknown line item; it is flagged for
  correction and cannot be saved without review and approval.
- A local payslip extractor is unavailable or fails; no salary record is saved,
  no network fallback occurs, and manual salary entry remains available.
- A draft expires or source-file deletion fails; expiry and deletion status
  remain visible and cleanup retries the removal.
- Hostinger extraction or scheduled-cleanup capability is unverified;
  production payslip uploads remain disabled.
- A consumption entry has a quantity but no compatible unit, inconsistent
  meter period, or a duplicate linked bill; monetary records remain correct and
  incompatible quantities are not compared.
- A rental period crosses a month, rent is partial or late, a deposit is
  refunded, the property is vacant, or a cost is shared; periods and cash
  movements remain distinguishable and are not double counted.
- A vacancy has no end date, an end date precedes its start date, or its
  inclusive period overlaps an active lease; open periods remain visible,
  invalid periods are rejected, and an overlap never silently changes a lease.
- A user removes or anonymizes a tenant alias; the alias is cleared while
  non-identifying lease and financial history remains, without retaining
  contact details or free-text tenant notes.
- A goal progress entry is recorded with or without a transaction link; its
  progress is shown once and it never creates or changes an account movement.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The system MUST allow one authenticated user to create, edit, and
  review monthly budgets with named line items, categories, and planned IDR
  amounts.
- **FR-002**: The system MUST store planned and actual amounts separately and
  show their variance without overwriting the planned amount.
- **FR-003**: The system MUST support recurring bills, one-time expenses,
  irregular household spending, and planned giving with category and notes.
- **FR-004**: The system MUST capture bill due date, paid date, actual amount,
  payment method/account, status, and notes when supplied.
- **FR-005**: The system MUST allow recurring bills to be changed, paused, or
  made inactive without losing prior-month history.
- **FR-006**: The system MUST preserve due month and payment month separately
  and identify the period basis used in reports.
- **FR-007**: The system MUST record salary and other income with period,
  received date, source, and optional notes.
- **FR-008**: The system MUST support variable salary components where supplied,
  including base salary, commission, allowances, bonuses/holiday pay, claims,
  benefits/perquisites, tax allowance, employee/employer contributions, income
  tax, other deductions, and take-home pay.
- **FR-009**: The system MUST preserve a link between salary summaries and
  component records and flag mismatches without changing either value.
- **FR-010**: The system MUST allow original payslip image/PDF retention to be
  optional; see FR-057 for retention and deletion behavior.
- **FR-011**: The system MUST support manually entered salary records and
  review-first payslip PDF/image salary drafts; see FR-054–FR-058 for extraction,
  approval, retention, and provider-privacy requirements.
- **FR-012**: The system MUST allow user-defined income sources and preserve
  fiscal-year or quarter metadata when supplied.
- **FR-013**: The system MUST allow accounts to be defined and opening/current
  balances to be entered with dates.
- **FR-014**: The system MUST preserve dated account balance snapshots without
  replacing prior snapshots.
- **FR-015**: The system MUST keep income, expense, account transfer,
  credit-card payment, and balance snapshot records distinct.
- **FR-016**: The system MUST prevent a transfer or card payoff from being
  counted as a new expense when its underlying purchase is already recorded.
- **FR-016A**: The system MUST compare each balance snapshot to the underlying
  records using exact reconciliation and MUST show any non-zero difference for
  review without changing the snapshot.
- **FR-017**: The system MUST show the source account or payment method when
  known.
- **FR-024**: The system MUST generate income-zakat estimates only from
  explicitly selected sources and assumptions.
- **FR-025**: The system MUST make rates, eligible sources, timing, thresholds,
  deductions, and other assumptions visible and configurable before use.
- **FR-025A**: The system MUST allow the user to configure a salary rate,
  initially set to 2.5% of monthly take-home pay, and a rental-income rate,
  initially set to 5%; the user MUST be able to enter a custom percentage for
  other income sources.
- **FR-026**: The system MUST show inputs, period, source breakdown, selected
  assumptions, formula, result, and prior payments for every estimate.
- **FR-027**: The system MUST label estimates as non-authoritative estimates
  for the user's review.
- **FR-028**: The system MUST record actual zakat and other giving payments
  separately from estimates.
- **FR-029**: The system MUST show estimated, paid, and remaining amounts
  distinctly.
- **FR-030**: The system MUST allow goals with target amount, target date,
  dated progress entries, editing, and archiving. Each progress entry MUST be
  owner-scoped, belong to one goal, record an IDR amount, and optionally link
  to an existing ledger transaction; it MUST NOT create or change a cash
  movement.
- **FR-031**: The system MUST provide monthly, ranged, and annual reports with
  income, actual spending, budget-versus-actual, net cash flow, category
  spending, account snapshots, goals, and estimated-versus-paid contributions.
- **FR-032**: The system MUST identify the date or period basis for each report
  total and allow drill-down to underlying records.
- **FR-033**: The system MUST compare periods and keep report totals consistent
  with saved records.
- **FR-034**: The system MUST require authentication and prevent access to
  another user's records.
- **FR-035**: The system MUST validate user input and provide understandable
  errors without exposing private data in URLs, routine logs, or public pages.
- **FR-036**: The system MUST allow the user to correct and delete owned records.
  Archived budgets remain reportable but are read-only; their line items cannot
  receive new transaction assignments. Retired budget lines preserve their
  planned values and linked actuals and cannot receive new assignments.
- **FR-037**: The system MUST collect only information needed for the requested
  functions.
- **FR-038**: The system MUST NOT connect to banks, scrape bank sites, request
  bank login credentials, provide tax or investment advice, or provide
  religious rulings.
- **FR-039**: The system MUST provide a polished branded interface with a
  FinTrack app logo and consistent visual treatment across financial workflows.
- **FR-040**: The system MUST provide a responsive web interface that supports
  touch-friendly phone layouts and desktop layouts for data entry and review.
- **FR-041**: The system MUST provide keyboard access and visible focus, useful
  labels and accessible names, logical focus order, readable text, and
  understandable field-associated error feedback that does not rely on color
  alone.
- **FR-042**: The system MUST allow the authenticated user to change or remove
  a profile photo.
- **FR-043**: The system MUST validate profile-photo files before storage,
  reject unsafe or malformed files, and prevent private photo data from
  appearing in public URLs or routine logs. Only JPEG, PNG, and WebP files up
  to 5 MiB are accepted.
- **FR-044**: The system MUST allow the authenticated user to change a password
  by re-authenticating with the current password and confirming the new
  password. New passwords MUST be at least 12 characters; no additional
  composition rules apply. A successful change MUST invalidate all sessions,
  including the current session.
- **FR-045**: The system MUST allow multiple bank accounts and digital wallets
  to be created, edited, archived, and reviewed without direct bank access.
- **FR-046**: The system MUST store and display only safe masked account
  identifiers for bank accounts and digital wallets, accepting only a
  non-identifying label or masked suffix and never requesting or storing a full
  identifier. It MUST NOT store banking passwords, PINs, or full payment
  credentials.
- **FR-047**: The system MUST authorize every profile, account, and wallet
  read/write on the server and MUST validate all related input.
- **FR-048**: The system MUST preserve an existing CSS/JavaScript stack and
  conventions where practical; if no stack exists, the implementation choice
  MUST remain an explicit planning decision.
- **FR-049**: The system MUST remain a responsive web application and MUST NOT
  require native iOS or Android applications.
- **FR-050**: Before launch, an external one-time preparation step MUST turn
  historical workbooks into a private, rerunnable SQL seed targeting the
  canonical MySQL schema; this is a database setup operation, not an application
  import feature, user-facing workflow, or administrator importer.
- **FR-051**: Historical transactions, income, salary components, plans, and
  snapshots MUST use the same canonical domain model as live records, and the
  dashboard MUST read persisted records without requiring source workbooks.
- **FR-052**: The private seed MUST use stable source-derived duplicate keys
  and payload fingerprints for each canonical record type; rerunning identical
  seed SQL MUST create no duplicate rows or balance changes, and conflicting
  content under an existing key MUST be reported rather than silently replaced.
- **FR-053**: The seed MUST assign every record to the explicitly selected
  owner, preserve source-row provenance where appropriate, and MUST NOT expose
  the seed, source files, payload, or reconciliation report through web paths,
  Git, fixtures, or CI logs.
- **FR-065**: Cutover MUST specify one explicit cutoff date and confirmed
  end-of-day reference balance for every mapped account. Each account's opening
  balance and date MUST anchor to that confirmed cutoff; the live application
  balance calculation MUST apply only posted ledger transactions dated
  strictly after that cutoff.
- **FR-066**: Seeded historical transactions at or before cutover MUST NOT be
  applied again to the post-cutover balance. Plans, forecasts, subtotals,
  balance snapshots, and non-cash records MUST NOT be treated as cash flow.
- **FR-067**: Seed reconciliation MUST use the application's actual per-account
  balance calculation to compare each historical reported balance with the
  prior confirmed balance plus mapped posted transactions through that
  snapshot's end-of-day. It MUST report the cutoff, reference balance,
  computed balance, difference, and unresolved source rows for every account.
  If no prior confirmed balance anchor exists, reconciliation MUST identify the
  history as underdetermined rather than inventing one. Matching balances MUST
  NOT be presented as proof of complete history.
- **FR-068**: Seed preparation MUST flag ambiguous transfers, probable
  duplicates, missing dates, missing or ambiguous account mappings, and
  unexplained differences for review. It MUST NOT invent balancing entries.
- **FR-054**: The system MUST retain the existing manual salary-entry workflow
  and support local-only intake of PDF, JPEG/JPG, and PNG payslips up to 10 MB
  per file and five pages per PDF; HEIC is out of scope. Production uploads
  MUST remain disabled until Hostinger extraction and scheduled-cleanup
  capabilities are verified.
- **FR-055**: Payslip extraction MUST support variable layouts and line items,
  preserve source evidence for review, and flag missing, unknown, ambiguous, or
  unscored fields and meaningful native field scores below 90%. The system MUST
  NOT invent confidence scores.
- **FR-056**: The system MUST NOT save payslip-derived salary or component
  records until the owner has reviewed, corrected or confirmed, and explicitly
  approved the values to be saved. Approval MUST atomically create salary and
  component records and a unique same-owner review link; repeated or concurrent
  approval MUST return the existing salary record without creating duplicates.
  The same transaction MUST clear draft payload fields after successful
  persistence.
  At or after `draft_expires_at`, an unapproved review MUST be non-readable as a
  draft, non-editable, and non-approvable regardless of cleanup/scheduler
  status. An already approved review remains retryable through its saved salary
  link.
- **FR-057**: The system MUST delete original payslips by default, retain them
  for 30 days from approval only on explicit owner opt-in, permit earlier owner
  deletion, and expire unapproved drafts and all source material after 24 hours.
  At expiry, clear `file_name`, `file_hash`, `extracted_fields`, `line_items`,
  `reviewed_fields`, `confidence_by_field`, `unknown_fields`, `corrections`,
  and `source_text_reference`; retain only the minimal expiry/ownership state
  and an opaque source reference needed for deletion retries. On approval,
  clear those same draft fields while preserving approved salary records and
  the `salary_record_id` retry link. Cleanup MUST retry failed file removal.
  Extracted text and rasterized intermediates MUST be purged on approval.
- **FR-058**: Payslips and extracted text MUST be processed locally and MUST
  NOT be transmitted to third parties or use network fallback.
- **FR-059**: The system MUST support expense and usage analytics for
  electricity, water, phone/mobile, internet, household costs, and vehicle
  fuel/maintenance; usage quantity and unit MUST be captured when available.
- **FR-060**: Consumption quantities MUST be compared only across compatible
  units and MUST remain distinct from monetary expense totals.
- **FR-061**: The system MUST separately manage one house and one apartment as
  rental properties, including tenants, leases, rent due/paid, deposits,
  dated vacancy periods, operating costs, and per-property and combined net
  cash flow. Vacancy start and supplied end dates are inclusive, the end may
  be open, and periods overlapping an active lease are rejected.
- **FR-062**: Rental deposits MUST remain distinct from income, and rental
  amounts linked to general income/expense records MUST NOT be counted twice.
- **FR-063**: The system MUST authorize every payslip, consumption, and rental
  read/write on the server and keep the associated data private.
- **FR-064**: A payment, bill, budget actual, consumption detail, rental rent,
  deposit, or operating cost that describes the same cash movement MUST be
  linked or classified so that dashboards and reports count that movement once.
- **FR-069**: V1 rental tenant records MUST contain only an optional
  non-identifying alias; contact details and free-text tenant notes are out of
  scope. On user request the alias MUST be cleared/anonymized while
  non-identifying lease and financial history is preserved. No automatic
  retention period is assumed.
- **FR-070**: The system MUST record owner-scoped vacancy intervals per
  property. It MUST reject end dates before start dates and intervals
  overlapping an active lease; see FR-061 for inclusive dates and open-end
  behavior.

### Key Entities *(include if feature involves data)*

- **User**: An authenticated owner identity whose canonical identifier scopes all
  private financial records.
- **Monthly Budget**: A reporting month containing named planned line items,
  categories, and separately recorded actual values.
- **Budget Line Item**: A planned category amount whose actuals link to saved
  cash-movement records rather than duplicating them.
- **Bill**: A recurring or one-time commitment with due date, status, actual
  amount, paid date, payment account/method, and notes.
- **Income Record**: A salary or other-income record with period, received
  date, source, amount, and optional metadata.
- **Income Source**: A user-defined source label retained for historical
  records when later made inactive.
- **Salary Component**: A named component of a salary record, including
  earnings, allowances, contributions, deductions, or take-home pay.
- **Account**: A bank, cash, card, or digital-wallet account with a name,
  provider, balance history, and a safe masked identifier where applicable.
- **User Profile**: An authenticated user's display details, profile-photo
  reference, and password-change state.
- **Transaction**: A dated income, expense, transfer, or card-payment record
  linked to an account when known.
- **Balance Snapshot**: A dated account balance checkpoint that remains
  separate from transactions.
- **Seed Provenance**: A stable source-derived record key and source payload
  fingerprint attached to canonical records established by the private SQL
  seed, used for idempotent reruns without creating an application import
  workflow.
- **Payslip Review**: A user-reviewed extraction of salary fields and line
  items, including source text, confidence/unknown flags, corrections,
  approval, and optional original-document retention.
- **Consumption Record**: A dated household or vehicle consumption expense
  with supported category, optional quantity/unit, and a link to its unique
  underlying financial transaction.
- **Rental Property**: A house or apartment with occupancy, tenant/lease,
  rent, deposit, and operating-cost history.
- **Rental Vacancy**: An owner-scoped inclusive date interval for a property's
  vacancy, with an optional end date and no overlap with an active lease.
- **Rental Lease**: A property and tenant association with lease dates, rent
  terms, and status.
- **Rental Charge/Payment**: Rent due and paid amounts with due and payment
  dates, outstanding balance, and links to the underlying income movement.
- **Rental Deposit**: A refundable or settled deposit associated with a tenant
  and lease, distinct from income.
- **Rental Cost**: A property-linked operating cost linked to its underlying
  expense movement, used in net cash-flow reporting.
- **Zakat Estimate**: A non-authoritative estimate with selected sources,
  assumptions, formula, period, inputs, result, and prior payments.
- **Contribution**: An actual zakat, infaq, sadaqah, waqf, or other giving
  payment with date, amount, category, account/payment method, and notes.
- **Goal**: A named target with amount, target date, progress entries, status,
  and archive state.
- **Goal Progress Entry**: An owner-scoped dated IDR progress amount belonging
  to a goal and optionally referencing an existing transaction without creating
  another cash movement.
- **Report Period**: A selected month, range, or annual period with an explicit
  date basis.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: At least 95% of users can create a monthly budget with line items,
  planned amounts, and categories without assistance.
- **SC-002**: At least 95% of users can record and settle a bill, including
  cross-month payment, without assistance.
- **SC-003**: At least 95% of users can enter a variable salary with component
  details and identify a mismatch for review.
- **SC-004**: 100% of synthetic seed-to-dashboard tests show persisted
  historical domain records without requiring source workbooks or an
  application importer.
- **SC-005**: 100% of generated reports identify the date/period basis and
  provide drill-down to the underlying saved records.
- **SC-006**: 100% of account transfers and card payoffs are classified without
  duplicate expense counting in tested scenarios; linked goal progress entries
  also create no second cash movement.
- **SC-007**: 100% of tested authorization scenarios prevent access to another
  user's financial records.
- **SC-008**: 100% of tested zakat estimates show selected sources, assumptions,
  formula, period, result, and non-authoritative labeling.
- **SC-009**: At least 90% of users can create a goal and record progress without
  assistance.
- **SC-010**: At least 90% of users can correct or delete an owned record and
  verify that report totals update consistently.
- **SC-011**: 100% of synthetic seed reruns produce no duplicate rows or
  balance changes, and conflicting source keys are reported rather than
  silently overwritten.
- **SC-012**: Users can complete a monthly review of income, bills, budgets,
  accounts, goals, and giving in 10 minutes or less in a representative
  workflow. The validation records elapsed time and passes only at 10 minutes
  or less.
- **SC-013**: In representative phone and desktop viewport tests, at least 95%
  of tested data-entry and review tasks complete without horizontal page
  scrolling or inaccessible controls. Use 375x812 CSS pixels for phone and
  1366x768 CSS pixels for desktop; report pass/total and rate separately for
  each viewport, counting individual task/control checks rather than one
  aggregate result per workflow.
- **SC-014**: 100% of tested interactive pages provide keyboard access,
  keyboard-visible focus, accessible names, logical focus order, and perceivable
  field-associated error feedback that does not rely on color alone.
- **SC-015**: 100% of tested profile-photo and password-change scenarios reject
  invalid input, preserve authorization, and avoid exposing secrets or private
  file data in URLs or routine logs. Tests enforce JPEG/PNG/WebP up to 5 MiB,
  the 12-character minimum with no composition rules, and invalidation of all
  sessions after a successful password change.
- **SC-016**: 100% of tested bank-account and digital-wallet records show only
  a non-identifying label or masked suffix and contain no full identifier,
  banking password, PIN, or full payment credential.
- **SC-017**: At least 90% of users can change or remove a profile photo and
  change a password without assistance.
- **SC-018**: 100% of synthetic seed fixtures reconcile each mapped account's
  historical snapshot intervals from a prior confirmed balance using the
  application's actual balance calculation and show cutoff,
  reference/computed balances, differences, and unresolved rows.
- **SC-019**: 100% of seed rerun tests use stable source keys to avoid duplicate
  rows or balance changes, including when a seed payload is applied again.
- **SC-020**: 100% of synthetic dashboards derive historical totals from
  persisted canonical records, exclude plans/forecasts/snapshots/subtotals
  from cash flow, and do not double count cutover activity.
- **SC-021**: 100% of payslip extraction test cases with missing, unknown,
  ambiguous, or unscored fields, or meaningful native scores below 90%, are
  flagged; no score is invented and no payslip-derived record is saved before
  explicit owner approval. Repeated and concurrent approval creates exactly
  one linked salary record.
- **SC-022**: 100% of payslip tests confirm local-only processing, 24-hour
  expiry with immediate rejection of unapproved reads/edits/approval even when
  cleanup is late, scrubbing of draft payload columns, default original
  deletion and extracted-text purge on approval, preservation of approved
  salary/link for retries, optional 30-day original retention from approval,
  owner-initiated deletion, and retryable cleanup.
- **SC-023**: 100% of tested supported consumption categories can be reported
  by period, and usage comparisons exclude incompatible or missing units.
- **SC-024**: 100% of rental test cases show due, paid, outstanding, deposit,
  inclusive vacancy intervals, property costs, and net cash flow separately
  without double counting linked cash movements; open, invalid, and
  active-lease-overlap vacancy cases are tested.
- **SC-025**: 100% of tests deny cross-user access to seeded records, payslip
  drafts, consumption records/analytics, and rental data. Seeded-record tests
  cover application routes, reports, and drill-downs using two synthetic users,
  an own-record positive control, and denied writes that leave data unchanged.
  Consumption tests cover cross-user read/write denial, exclude the other
  owner's data from analytics, and verify an own-record positive control and
  unchanged data after denied writes. Payslip-draft and rental tests likewise
  verify cross-user read/write denial, an own-record positive control, and
  unchanged data after denied writes.
- **SC-026**: At least 95% of representative phone and desktop workflows for
  dashboard and normal post-cutover entry, payslip review, consumption entry
  and analytics, and separate house/apartment rental tracking complete without
  horizontal page scrolling or inaccessible controls. At 375x812 and 1366x768
  CSS pixels, report pass/total and rate per viewport; require at least 95%.
  Count individual task/control checks rather than one aggregate result per
  workflow.
  Keyboard and assistive-technology assertions remain covered separately by
  SC-014.
- **SC-027**: 100% of synthetic cutover tests show each account's explicit
  cutoff, reference balance, computed balance, difference, and unresolved rows;
  history without a prior confirmed balance anchor is reported as
  underdetermined, and no test treats a matching balance as proof that history
  is complete.

## Assumptions

- The first release serves one authenticated person managing household
  finances in Indonesia.
- The initial currency is Indonesian rupiah (IDR), and no automatic currency
  conversion or exchange-rate inference is required.
- Manual entry is the live data-entry method from cutover onward; there is no
  CSV/Excel import feature.
- Existing Excel workbooks and payslip PDFs are examples of workflow and
  record structure, not policy or authoritative calculation rules.
- A stored payslip image/PDF is optional and not needed to complete salary
  entry.
- User-selected reporting periods are explicit; due month, payment month,
  earning period, received date, and snapshot date may differ.
- The application does not require direct bank access or bank login credentials.
- Exact runtime, hosting, and deployment constraints are deferred to planning.
- The first release is a responsive web application rather than native iOS or
  Android.
- Existing workbooks are used only by an external, private, one-time preparation
  step that produces a rerunnable SQL seed targeting the canonical MySQL schema.
  The seed and real workbook data stay outside the application repository and
  web-accessible paths.
- At cutover, each mapped account uses a confirmed end-of-day balance at an
  explicit cutoff date as its opening balance; only posted transactions dated
  strictly after that date change the live account balance.
- Historical activity already reflected in a cutover balance is not applied
  again. Historical cash records, budget plans, salary, and snapshots retain
  their canonical record types and distinct cash-flow semantics.
- The seed is idempotent by stable per-record source keys and payload
  fingerprints; ambiguous transfers, duplicates, missing dates/account mappings,
  and unexplained differences require review, never fabricated adjustments.
- The initial rental scope is one house and one apartment; household
  consumption analytics cover the named categories and do not imply automated
  utility-provider integrations.
- Extracted payslip content is untrusted until explicitly reviewed and approved.
- Payslips, extracted text, and rasterized intermediates are processed locally;
  no third-party transmission or network fallback is allowed.
- Unapproved payslip drafts expire after 24 hours. Originals are deleted by
  default after approval; explicit opt-in retains only the original for 30 days.
- Production payslip uploads remain disabled until Hostinger extraction,
  private-storage, and cleanup-scheduling capabilities are verified.
- No existing CSS/JavaScript stack was found in the repository snapshot;
  preserving an existing stack is preferred, while any new stack choice remains
  a planning decision.
- A formal accessibility standard remains to be selected; responsive
  regression viewports are 375x812 CSS pixels and 1366x768 CSS pixels.

## Confirmed Requirements and Boundaries

- Confirmed scope: one-person household finances, IDR, monthly budgets,
  recurring/one-time bills, salary and other income, accounts and snapshots,
  goals, dashboard/reports, and configurable zakat
  estimates with actual contributions, a polished responsive web interface,
  secure profile management, multiple bank/digital-wallet accounts, historical
  records established via a private external SQL seed, reviewed payslip
  extraction, consumption analytics, and separate house/apartment rental
  management.
- Confirmed exclusions: direct bank integrations, automatic bank scraping,
  investment trading, tax filing, multi-user collaboration, tax advice,
  investment advice, and religious rulings.
- Confirmed privacy boundary: authentication and authorization are mandatory;
  private financial data must not appear in public URLs, routine logs, analytics,
  or public pages.
- Confirmed financial boundary: planned and actual values remain separate;
  estimates are not paid expenses; transfers and card payoffs are not duplicate
  expenses.
- Confirmed interface boundary: the first release is responsive web only;
  native iOS and Android are excluded.
- Confirmed credential boundary: banking passwords, PINs, full payment
  credentials, and bank login credentials must never be stored.
- Confirmed seed boundary: a private external one-time preparation step creates
  a rerunnable SQL seed against the canonical schema; no workbook uploader,
  parser, mapping/preview UI, app importer, or admin importer is in scope.
- Confirmed cutover boundary: account opening balances are confirmed at an
  explicit cutoff and the seeded ledger is reconciled with the application's
  actual account-balance calculation. No balancing entries are invented.
- Confirmed payslip boundary: local-only processing; all extracted values
  require owner review and explicit approval before saving; originals are
  deleted by default, with explicit 30-day retention opt-in and 24-hour expiry
  for unapproved drafts.
- Confirmed double-counting boundary: each cash movement is counted once even
  when represented as a bill settlement, expense, consumption detail, rental
  charge, linked income/cost, or account movement.

## Open Questions for Planning

- The external seed preparation still requires private inspection of the source
  workbooks and confirmed per-account cutoff balances; neither source data nor
  seed SQL should be committed or added to fixtures/CI.
- What exact cutoff date and source periods should be used for each account,
  which supplied balance evidence is authoritative, and is there a prior
  confirmed balance snapshot for each account to independently reconcile its
  historical transactions?
- Hostinger parser/OCR runtime, private-storage, and scheduled-cleanup
  compatibility remains unverified; production uploads remain disabled until
  these capabilities are verified.
- Which salary fields and unknown line-item categories should be offered as
  standard mappings?
- Which canonical units should consumption analytics recognize for each
  category, and how should a user define additional compatible units?
- Does the rental scope remain exactly one house and one apartment, or should
  the user be able to add more properties later?
- Which existing CSS/JavaScript stack, if any, should be preserved? The
  repository snapshot contains no CSS or JavaScript manifests or source files.
- Which formal accessibility standard should apply?
- Which logo source, brand colors, and icon/export formats should be approved?
