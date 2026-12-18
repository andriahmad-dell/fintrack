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
- Q: How should sample workbook mappings be handled? → A: Provide preset mappings
  for known sample sheets and columns, but require the user to confirm them
  before an import is applied.
- Q: When should a balance snapshot be marked for review? → A: Use exact
  reconciliation; any difference between the snapshot and underlying records
  must remain visible for review.
- Q: What application form should the first release use? → A: Assume a
  responsive web application, not native iOS or Android.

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
   mismatch for review without changing either value.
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

### User Story 6 - Import CSV/Excel Records Safely (Priority: P1)

The user selects a CSV/Excel file, maps columns, previews records, resolves
warnings, and applies only an approved import.

**Why this priority**: Safe migration from existing spreadsheets is a core
reason for adopting FinTrack.

**Independent Test**: Import a file with valid, invalid, and duplicate rows,
then verify that only the approved rows are saved and all warnings are visible.

**Acceptance Scenarios**:

1. **Given** a user-selected file is opened, **When** the user maps source
   columns to supported fields, **Then** the application shows a preview with
   date, amount, category/source, account, and warnings.
2. **Given** required fields are missing or malformed, **When** the preview is
   generated, **Then** the application marks affected rows and does not save
   them automatically.
3. **Given** invalid rows are present, **When** the user corrects, skips, or
   cancels them, **Then** the application applies only the explicitly approved
   rows and explains any omitted rows.
4. **Given** a likely duplicate file or row is detected, **When** the user
   reviews the import, **Then** the application asks for a decision before
   saving duplicates.
5. **Given** a file contains ambiguous or irregular sheet layouts, **When** the
   user reviews the mapping, **Then** the application does not silently infer
   ambiguous columns or partially import the file.
6. **Given** an import is applied, **When** the user audits a saved record,
   **Then** the application provides original values or source-row context when
   useful.

---

### User Story 7 - Review Dashboard and Reports (Priority: P1)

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

---

### User Story 8 - Create and Track a Financial Goal (Priority: P2)

The user creates, edits, archives, and tracks goals with target amounts,
target dates, and progress entries.

**Why this priority**: Goal tracking is valuable but depends on core income,
expense, and account records.

**Independent Test**: Create a goal, add contributions, and verify progress,
remaining amount, and archive behavior.

**Acceptance Scenarios**:

1. **Given** the user creates a goal, **When** the user enters a target amount,
   target date, and name, **Then** the application saves the goal.
2. **Given** a goal exists, **When** the user records contributions, **Then**
   the application shows progress and remaining amount without changing the
   target.
3. **Given** a goal is no longer active, **When** the user archives it, **Then**
   its history remains available and it is excluded from active goal views.

---

### User Story 9 - Configure and Review a Zakat Estimate (Priority: P2)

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

### User Story 10 - Record a Contribution and Correct Records (Priority: P2)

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

### User Story 11 - Use a Polished, Responsive Branded Interface (Priority: P1)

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

### User Story 12 - Manage a Secure User Profile (Priority: P2)

The user can change or remove a profile photo and change a password through
authenticated, validated flows.

**Why this priority**: Profile controls are a frequent account-management
workflow and must protect private identity and authentication data.

**Independent Test**: Change and remove a profile photo, then change a password
with valid and invalid inputs, and verify authorization and secure file handling.

**Acceptance Scenarios**:

1. **Given** the authenticated user opens profile settings, **When** the user
   selects a valid photo, **Then** the application validates, stores, and
   displays the photo without exposing it in a public URL or routine log.
2. **Given** the user selects an invalid or unsafe photo, **When** upload is
   attempted, **Then** the application rejects it with an understandable error
   and leaves the current photo unchanged.
3. **Given** the user removes a profile photo, **When** the removal is
   confirmed, **Then** the active photo is removed and a safe fallback is shown.
4. **Given** the user changes a password, **When** the current password and
   matching new-password confirmation are valid, **Then** the application
   updates the password and does not expose password values in errors or logs.
5. **Given** the user enters an incorrect current password or mismatched
   confirmation, **When** change-password is submitted, **Then** the application
   rejects the request and preserves the existing password.
6. **Given** another user attempts profile or password access, **When** the
   request is made, **Then** server-side authorization prevents access or
   changes.

---

### User Story 13 - Bootstrap Historical Finance from Excel Workbooks (Priority: P1)

The user imports the supplied Excel workbooks once to establish a persistent
historical record of monthly plans and actual expenses, salary, balances, dates,
and notes, then reconciles the saved history before using the dashboard.

**Why this priority**: Historical records are needed for meaningful initial
reports and to prevent the user from re-entering existing financial history.

**Independent Test**: Preview a historical workbook, map its data, reconcile
monthly totals and balances, approve it, and verify persisted records appear in
the initial dashboard without duplicate or partial saving.

**Acceptance Scenarios**:

1. **Given** the user selects a historical Excel workbook, **When** its sheets
   are analyzed, **Then** the application previews candidate mappings for
   monthly planned and actual expenses, salary history, balances, dates, and
   notes without saving records.
2. **Given** workbook sheets or columns are irregular or ambiguous, **When**
   the preview is prepared, **Then** the application identifies unknown fields
   and requires the user to map, correct, or exclude them rather than guessing.
3. **Given** mapped history is previewed, **When** the user reconciles it,
   **Then** the application shows source totals and target totals by period and
   record type, highlights differences, and requires resolution or explicit
   acceptance of documented differences before approval.
4. **Given** the workbook contains rows or files already imported, **When**
   duplicate detection runs, **Then** duplicates are identified and require an
   explicit keep, skip, or replace decision before any records are saved.
5. **Given** the user approves a valid historical import, **When** saving
   completes, **Then** approved records are persisted atomically with source
   workbook and row context, and the initial dashboard is calculated from those
   saved records.
6. **Given** the user cancels or an approved import fails, **When** the
   operation ends, **Then** no partial records are left behind and the source
   preview remains available for correction or retry.
7. **Given** historical records include both plan and actual values, **When**
   dashboard totals are calculated, **Then** planned amounts are not counted as
   cash expenses and imported balances do not create duplicate transactions.

---

### User Story 14 - Review and Approve Future Salary from Payslips (Priority: P1)

The user can enter salary manually or provide a payslip PDF/image for text
extraction or OCR, review and correct extracted fields and line items, and
approve only verified salary records for saving.

**Why this priority**: Salary changes and variable payslip layouts require a
repeatable workflow that preserves accuracy without treating extraction as
authoritative.

**Independent Test**: Submit payslips with different layouts and line items,
review confidence warnings, correct extracted values, approve a record, and
verify that only approved values persist and original-file retention is optional.

**Acceptance Scenarios**:

1. **Given** the user chooses manual salary entry, **When** salary components,
   period, received date, and notes are supplied, **Then** the application
   saves them through the existing salary record workflow.
2. **Given** the user uploads a payslip PDF or image, **When** extraction runs,
   **Then** the application presents recognized salary fields and line items
   with their source text and confidence or an explicit unknown/low-confidence
   status.
3. **Given** a payslip has a changed layout, unfamiliar line item, or
   low-confidence value, **When** the extraction is reviewed, **Then** the
   application flags it for user mapping, correction, or exclusion and does
   not silently infer or discard it.
4. **Given** extraction results are displayed, **When** the user has not
   reviewed and approved them, **Then** no salary records are saved.
5. **Given** the user corrects extracted values and approves the review, **When**
   the record is saved, **Then** only reviewed values become persistent salary
   and component records, with extraction provenance retained as appropriate.
6. **Given** the user declines original-document retention, **When** salary
   extraction and approval are complete, **Then** the original payslip is
   deleted according to the disclosed workflow while approved salary data
   remains.
7. **Given** an external extraction provider would receive payslip content,
   **When** no explicit provider and privacy decision has been made, **Then**
   the application does not send the payslip to that provider.

---

### User Story 15 - Review Household Consumption and Usage (Priority: P2)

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

### User Story 16 - Manage the House and Apartment Rentals (Priority: P1)

The user manages rental activity separately for one house and one apartment,
including tenants and leases, rent due and paid, deposits, vacancy, operating
costs, and net cash flow.

**Why this priority**: Rental occupancy and costs have distinct periods and
cash-flow behavior that must not be conflated with general salary or household
spending.

**Independent Test**: Configure the house and apartment, record leases, rent
due and paid, a vacancy, deposits, and costs, then verify per-property and
combined net cash flow without duplicate income or expense counting.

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
4. **Given** a property is vacant, **When** the user records vacancy dates,
   **Then** no rent is represented as received for the vacant period.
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

### Edge Cases

- An unpaid or late bill remains visible as overdue and does not become a
  paid expense.
- A bill paid in a later month is reported in the payment month while its due
  month remains preserved.
- A salary can have zero pay, variable components, or a component value that
  does not reconcile to take-home pay.
- An import contains missing, malformed, ambiguous, or extra fields.
- An import contains likely duplicate files or rows and requires a user decision.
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
  or invalid new password; it is rejected without exposing password values.
- A bank account or wallet identifier is incomplete, full-length, or malformed;
  it is rejected or masked before storage.
- A user attempts to submit a banking password, PIN, or full payment credential;
  the request is rejected and no credential value is retained.
- A phone layout has long account names, long category labels, or large IDR
  values; controls remain usable and values remain readable.
- A keyboard-only user reaches a form or dialog; focus stays visible and no
  control becomes unreachable.
- A historical workbook has multiple header rows, missing dates, duplicate
  sheets, formula cells, unknown columns, or totals that do not reconcile; it
  remains unsaved until mapping and differences are reviewed and approved.
- A bootstrap file is retried or imported under a different filename; content
  fingerprints and row-level duplicate review prevent accidental duplication.
- A payslip contains an unreadable scan, unsupported format, changing layout,
  low-confidence value, or unknown line item; it is flagged for correction and
  cannot be saved without review and approval.
- A payslip extraction fails or is cancelled; no incomplete salary record is
  saved, and original-document retention follows the user's choice.
- A payslip would be processed by an external provider without an explicit
  privacy/provider decision; no data is transmitted.
- A consumption entry has a quantity but no compatible unit, inconsistent
  meter period, or a duplicate linked bill; monetary records remain correct and
  incompatible quantities are not compared.
- A rental period crosses a month, rent is partial or late, a deposit is
  refunded, the property is vacant, or a cost is shared; periods and cash
  movements remain distinguishable and are not double counted.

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
- **FR-010**: The system MUST allow a stored payslip image/PDF to be optional.
- **FR-011**: The system MUST support manually entered and user-provided
  spreadsheet salary records.
- **FR-012**: The system MUST allow user-defined income sources and preserve
  fiscal-year or quarter metadata when supplied.
- **FR-013**: The system MUST allow accounts to be defined and opening/current
  balances to be entered or imported with dates.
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
- **FR-018**: The system MUST support CSV/Excel imports for transactions,
  monthly budgets, salary records, and account balances where practical.
- **FR-019**: The system MUST provide column mapping and a preview before any
  import is applied.
- **FR-019A**: The system MUST offer preset mappings for known sample workbook
  sheets and columns, but MUST require the user to confirm every mapping before
  applying an import.
- **FR-020**: The system MUST show date, amount, category/source, account, and
  warnings in an import preview.
- **FR-021**: The system MUST validate required fields and formats, mark invalid
  rows, and allow correction, skip, or cancel without partial automatic import.
- **FR-022**: The system MUST detect likely duplicate files or rows and ask
  before importing duplicates.
- **FR-023**: The system MUST preserve original values or source-row context
  where useful for auditing.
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
  contributions, progress, editing, and archiving.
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
  appearing in public URLs or routine logs.
- **FR-044**: The system MUST allow the authenticated user to change a password
  by re-authenticating with the current password and confirming the new
  password.
- **FR-045**: The system MUST allow multiple bank accounts and digital wallets
  to be created, edited, archived, and reviewed without direct bank access.
- **FR-046**: The system MUST store and display only safe masked account
  identifiers for bank accounts and digital wallets and MUST NOT store banking
  passwords, PINs, or full payment credentials.
- **FR-047**: The system MUST authorize every profile, account, and wallet
  read/write on the server and MUST validate all related input.
- **FR-048**: The system MUST preserve an existing CSS/JavaScript stack and
  conventions where practical; if no stack exists, the implementation choice
  MUST remain an explicit planning decision.
- **FR-049**: The system MUST remain a responsive web application and MUST NOT
  require native iOS or Android applications.
- **FR-050**: The system MUST support a one-time historical bootstrap import
  from the user's Excel workbooks for monthly planned and actual expenses,
  salary history, balances, dates, and notes.
- **FR-051**: Historical bootstrap imports MUST provide sheet/column mapping,
  row-level preview, validation, duplicate protection, reconciliation by
  period and record type, and explicit user approval before saving.
- **FR-052**: Historical import approval MUST persist approved rows atomically
  with source file and row context; cancellation, unresolved rows, or failure
  MUST NOT leave partial records.
- **FR-053**: The initial dashboard MUST be based on approved, saved historical
  records; planned values and balance snapshots MUST NOT be counted as cash
  movements or expenses.
- **FR-054**: The system MUST retain the existing manual salary-entry workflow
  and support future payslip PDF/image intake for text extraction or OCR.
- **FR-055**: Payslip extraction MUST support variable layouts and line items,
  preserve extracted source text and confidence/unknown status for review, and
  flag low-confidence, unrecognized, or ambiguous fields for correction.
- **FR-056**: The system MUST NOT save payslip-derived salary or component
  records until the user has reviewed, corrected or confirmed, and explicitly
  approved the extracted values.
- **FR-057**: Original payslip PDF/image retention MUST be optional; the
  application MUST disclose the retention choice and delete unretained originals
  after the approved workflow according to the selected storage policy.
- **FR-058**: The system MUST NOT send payslips to a third-party service unless
  the user has made an explicit privacy and provider decision; no provider or
  data-sharing choice is presumed.
- **FR-059**: The system MUST support expense and usage analytics for
  electricity, water, phone/mobile, internet, household costs, and vehicle
  fuel/maintenance; usage quantity and unit MUST be captured when available.
- **FR-060**: Consumption quantities MUST be compared only across compatible
  units and MUST remain distinct from monetary expense totals.
- **FR-061**: The system MUST separately manage one house and one apartment as
  rental properties, including tenants, leases, rent due/paid, deposits,
  vacancy, operating costs, and per-property and combined net cash flow.
- **FR-062**: Rental deposits MUST remain distinct from income, and rental
  amounts linked to general income/expense records MUST NOT be counted twice.
- **FR-063**: The system MUST authorize every import, payslip, consumption, and
  rental read/write on the server and keep the associated data private.
- **FR-064**: A payment, bill, budget actual, consumption detail, rental rent,
  deposit, or operating cost that describes the same cash movement MUST be
  linked or classified so that dashboards and reports count that movement once.

### Key Entities *(include if feature involves data)*

- **Monthly Budget**: A reporting month containing named planned line items,
  categories, and separately recorded actual values.
- **Bill**: A recurring or one-time commitment with due date, status, actual
  amount, paid date, payment account/method, and notes.
- **Income Record**: A salary or other-income record with period, received
  date, source, amount, and optional metadata.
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
- **Import Batch**: A user-selected file, mapping, preview, validation result,
  and approved row set.
- **Historical Bootstrap Import**: A one-time workbook import with mapped
  monthly plan/actual expenses, salary, balances, dates, notes, reconciliation,
  duplicate decisions, and approved source-row provenance.
- **Payslip Review**: A user-reviewed extraction of salary fields and line
  items, including source text, confidence/unknown flags, corrections,
  approval, and optional original-document retention.
- **Consumption Record**: A dated household or vehicle consumption expense
  with supported category, optional quantity/unit, and a link to its unique
  underlying financial transaction.
- **Rental Property**: A house or apartment with occupancy, tenant/lease,
  rent, deposit, and operating-cost history.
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
- **SC-004**: At least 90% of users can complete a CSV/Excel import preview,
  resolve invalid rows, and approve a valid import without assistance.
- **SC-005**: 100% of generated reports identify the date/period basis and
  provide drill-down to the underlying saved records.
- **SC-006**: 100% of account transfers and card payoffs are classified without
  duplicate expense counting in tested scenarios.
- **SC-007**: 100% of tested authorization scenarios prevent access to another
  user's financial records.
- **SC-008**: 100% of tested zakat estimates show selected sources, assumptions,
  formula, period, result, and non-authoritative labeling.
- **SC-009**: At least 90% of users can create a goal and record progress without
  assistance.
- **SC-010**: At least 90% of users can correct or delete an owned record and
  verify that report totals update consistently.
- **SC-011**: 100% of tested invalid or duplicate import scenarios are blocked
  from automatic saving and require explicit user action.
- **SC-012**: Users can complete a monthly review of income, bills, budgets,
  accounts, goals, and giving in 10 minutes or less in a representative
  workflow.
- **SC-013**: In representative phone and desktop viewport tests, at least 95%
  of tested data-entry and review tasks complete without horizontal page
  scrolling or inaccessible controls.
- **SC-014**: 100% of tested interactive pages provide keyboard access,
  keyboard-visible focus, accessible names, logical focus order, and perceivable
  field-associated error feedback that does not rely on color alone.
- **SC-015**: 100% of tested profile-photo and password-change scenarios reject
  invalid input, preserve authorization, and avoid exposing secrets or private
  file data in URLs or routine logs.
- **SC-016**: 100% of tested bank-account and digital-wallet records show only
  masked identifiers and contain no stored banking password, PIN, or full
  payment credential.
- **SC-017**: At least 90% of users can change or remove a profile photo and
  change a password without assistance.
- **SC-018**: 100% of approved historical bootstrap test cases reconcile the
  imported source totals against saved records by period and record type, or
  show an explicit accepted difference; none save unresolved rows.
- **SC-019**: 100% of repeated or renamed bootstrap-file test cases identify
  previously imported files or rows for user review before saving duplicates.
- **SC-020**: 100% of tested dashboard totals after bootstrap are derived from
  saved history and exclude duplicate plan, snapshot, transfer, and payment
  representations.
- **SC-021**: 100% of payslip extraction test cases with low-confidence or
  unknown fields are flagged, and no payslip-derived record is saved before
  explicit user approval.
- **SC-022**: 100% of payslip tests confirm original-document retention is
  optional and no third-party transmission occurs without an explicit
  provider/privacy decision.
- **SC-023**: 100% of tested supported consumption categories can be reported
  by period, and usage comparisons exclude incompatible or missing units.
- **SC-024**: 100% of rental test cases show due, paid, outstanding, deposit,
  vacancy, property costs, and net cash flow separately without double
  counting linked cash movements.
- **SC-025**: 100% of tested historical import, payslip, consumption, and
  rental operations deny cross-user access.
- **SC-026**: At least 95% of representative phone and desktop workflows for
  historical import, salary review, consumption entry, and rental review
  complete without horizontal page scrolling or inaccessible controls.

## Assumptions

- The first release serves one authenticated person managing household
  finances in Indonesia.
- The initial currency is Indonesian rupiah (IDR), and no automatic currency
  conversion or exchange-rate inference is required.
- Manual entry and user-provided CSV/Excel imports are the initial data-entry
  methods.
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
- The supplied Excel workbooks are one-time historical bootstrap sources, not
  a recurring synchronization feed; future updates use manual entry or the
  reviewed payslip workflow.
- The initial rental scope is one house and one apartment; household
  consumption analytics cover the named categories and do not imply automated
  utility-provider integrations.
- Extracted payslip content is untrusted until explicitly reviewed and approved.
- No third-party payslip processing is enabled or presumed in the absence of an
  explicit privacy/provider decision.
- No existing CSS/JavaScript stack was found in the repository snapshot;
  preserving an existing stack is preferred, while any new stack choice remains
  a planning decision.
- Exact profile-photo formats and size limit, password policy and session
  invalidation behavior, account masking format, and formal accessibility
  standard are unresolved.

## Confirmed Requirements and Boundaries

- Confirmed scope: one-person household finances, IDR, monthly budgets,
  recurring/one-time bills, salary and other income, accounts and snapshots,
  safe spreadsheet imports, goals, dashboard/reports, and configurable zakat
  estimates with actual contributions, a polished responsive web interface,
  secure profile management, multiple bank/digital-wallet accounts, one-time
  historical Excel bootstrap, reviewed payslip extraction, consumption
  analytics, and separate house/apartment rental management.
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
- Confirmed import boundary: historical workbooks are imported once through
  preview, reconciliation, duplicate protection, and explicit approval.
- Confirmed payslip boundary: all extracted values require user review and
  approval before saving; originals are optional and third-party transmission
  requires an explicit privacy/provider decision.
- Confirmed double-counting boundary: each cash movement is counted once even
  when represented as a bill settlement, expense, consumption detail, rental
  charge, linked income/cost, or account movement.

## Open Questions for Planning

- The Excel workbooks are not present in the repository snapshot; what are the
  source filenames, worksheets, header layouts, and any workbook-specific
  reconciliation rules?
- Which extraction approach should be selected for PDF/image payslips, and
  should processing remain local-only? Any third-party provider requires an
  explicit privacy and provider decision before transmission.
- What are the permitted payslip image/PDF formats, size limits, temporary
  retention duration, and optional original-document retention policy?
- Which salary fields and unknown line-item categories should be offered as
  standard mappings, and what confidence threshold should trigger review?
- Which canonical units should consumption analytics recognize for each
  category, and how should a user define additional compatible units?
- Which tenant contact details and lease documents are necessary to retain,
  and what deletion/retention rules should apply to tenant data?
- Does the rental scope remain exactly one house and one apartment, or should
  the user be able to add more properties later?
- Which existing CSS/JavaScript stack, if any, should be preserved? The
  repository snapshot contains no CSS or JavaScript manifests or source files.
- Which profile-photo formats and maximum file size should be accepted?
- Which password policy and session-invalidation behavior should apply after a
  password change?
- Which masking format and validation rule should apply to bank and wallet
  identifiers?
- Which formal accessibility standard and browser/viewport matrix should be
  required for acceptance?
- Which logo source, brand colors, and icon/export formats should be approved?
