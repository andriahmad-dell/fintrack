# Data Model

## Ownership and Privacy

Every mutable record belongs to one authenticated user. Authorization is
performed on the server for every read and write. Sensitive values are never
placed in URLs or routine logs.

## Entities

### User

- `id`, `email`, `status`, `created_at`
- Validation: `id` is the canonical owner key referenced by every
  `owner_id`; email is unique, and disabled users cannot access records.

### MonthlyBudget

- `id`, `owner_id`, `year_month`, `status`
- `line_items`: `BudgetLineItem` records with named planned line items and
  category; actuals are linked to their underlying transaction records.
- `actual_values`: transaction references, not duplicate cash movements
- Validation: one budget per owner and year/month; no planned amount overwrite
  when actuals change. Forecasts and plans are not cash movements.

### BudgetLineItem

- `id`, `owner_id`, `budget_id`, `name`, `category`, `planned_amount`
- `seed_source_key`, `seed_payload_hash`
- Validation: seed keys are unique per owner and canonical record type;
  planned values remain distinct from actual transaction amounts.

### BillSeries

- `id`, `owner_id`, `name`, `category`, `recurrence`, `status`
- `anchor_due_date`, `anchor_day`, `next_due_date`, `notes`
- `recurrence` is monthly, quarterly, or yearly; `status` is active, paused, or
  inactive. Only an active series can create a future occurrence.
- Each occurrence requires explicit user approval and becomes a separate
  `Bill`; there is no background scheduler. Approving an occurrence advances
  `next_due_date` exactly once.
- Date advancement uses the original `anchor_day`. If a target month lacks
  that day, its last day is used without changing the anchor for later months.
- Editing `next_due_date` changes the next approved occurrence only; it does not
  reset `anchor_due_date` or `anchor_day` for later cadence advances.
- Updating, pausing, or inactivating a series affects future occurrences only;
  existing Bill occurrences retain their name, category, recurrence, and due
  date. Existing unpaid occurrences remain settleable.

### Bill

- `id`, `owner_id`, `series_id`, `name`, `category`, `recurrence`, `status`
- `due_date`, `paid_date`, `actual_amount`, `payment_account_id`
- `payment_method`, `transaction_id`, `notes`
- A one-time bill has a null `series_id` and `recurrence` of `one_time`.
  A recurring occurrence references its owner-scoped series and snapshots its
  cadence.
- Stored status is scheduled, unpaid, or paid. Overdue is derived for an
  unpaid bill whose due date is before the review date. Only settlement moves a
  bill to paid; payment fields remain null until settlement.
- Validation: a paid bill has `paid_date`, `actual_amount`, and a unique
  same-owner `transaction_id`; `payment_account_id`, when supplied, belongs to
  the same owner. The transaction is the single cash movement. Settlement notes
  are stored on that linked transaction; bill notes are retained.
- A series cannot have duplicate occurrences for the same owner and due date.

### IncomeRecord

- `id`, `owner_id`, `income_type`, `source_id`, `amount`
- `earning_period`, `received_date`, `source_name`, `notes`
- `fiscal_year`, `fiscal_quarter` when supplied
- `transaction_id`, `seed_source_key`, `seed_payload_hash`
- Salary records link to one or more `SalaryComponent` records.
- Validation: a seeded historical income row and its corresponding account
  movement are linked and counted once; seed keys are unique per owner and
  canonical record type. An account movement cannot be linked to multiple
  income records for the same owner.

### IncomeSource

- `id`, `owner_id`, `name`, `status`
- Validation: source names are unique per owner; inactive sources remain
  available for historical income records but cannot be selected for new ones.

### SalaryComponent

- `id`, `owner_id`, `income_record_id`, `component_type`, `amount`, `notes`
- `seed_source_key`, `seed_payload_hash`
- Component types include base salary, commission, allowances, bonus, claims,
  benefits, tax allowance, employee/employer contributions, income tax,
  deductions, and take-home pay.
- Validation: component values may be zero or signed where supported; a
  mismatch between components and take-home pay is flagged, not corrected.
  Reconciliation sums every supplied component other than `take_home_pay`
  using its signed amount and compares that total with `IncomeRecord.amount`.
  It does not infer signs, alter values, or claim a mismatch when no
  non-take-home component was supplied.

### Account

- `id`, `owner_id`, `name`, `provider`, `account_type`, `identifier_masked`
- `opening_balance`, `opening_date`, `status`
- `seed_account_key`
- Account types: bank, cash, card, or digital_wallet.
- Validation: bank and digital-wallet accounts accept only a non-identifying
  label or masked suffix; the full identifier is never requested or stored.
  Banking passwords, PINs, and full payment credentials are never stored. At
  cutover, `opening_balance` is the confirmed reference balance and
  `opening_date` is its explicit cutoff date. The balance calculation starts at
  this anchor and applies only posted transactions dated strictly after it.
  The external seed maps to an existing account through an explicit
  `seed_account_key`; it does not guess or silently create account mappings.

### UserProfile

- `id`, `owner_id`, `display_name`, `photo_reference`, `photo_status`
- `password_hash`, `password_updated_at`
- Validation: password values are stored only as a secure hash; new passwords
  have a 12-character minimum and no composition rules. A successful password
  change requires current-password re-authentication and matching confirmation
  and invalidates all sessions, including the current session. Profile-photo
  references are private and never exposed as public URLs.

### ProfilePhoto

- `id`, `owner_id`, `storage_key`, `mime_type`, `size_bytes`, `checksum`
- `status`
- Validation: only JPEG, PNG, or WebP files up to 5 MiB (5,242,880 bytes) are
  accepted. Unsafe metadata and executable content are rejected.

### Transaction

- `id`, `owner_id`, `transaction_type`, `status`, `amount`, `date`, `category`
- `account_id`, `counter_account_id`, `budget_line_item_id`, `source_name`,
  `notes`
- `seed_source_key`, `seed_payload_hash`
- Types: income, expense, transfer, and card payment. Amounts are positive
  whole-IDR magnitudes; transaction type and account direction determine the
  signed effect.
- Status values: posted or void; void transactions do not affect a balance.
- Validation: transfers use two accounts; card payments are not also expense
  records when their underlying purchases are present. Only posted transactions
  affect balances. Seeded historical records retain their actual dates and
  canonical transaction types, but transactions on or before an account's
  cutoff do not change its anchored post-cutover balance.

### BalanceSnapshot

- `id`, `owner_id`, `account_id`, `snapshot_date`, `reported_balance`
- `calculated_balance`, `difference`, `review_status`
- `seed_source_key`, `seed_payload_hash`
- Validation: each historical snapshot interval is calculated from the prior
  confirmed snapshot plus posted, mapped transactions dated after that anchor
  through the snapshot date, inclusive. If there is no prior confirmed anchor,
  the interval is underdetermined and remains unresolved. Any non-zero
  difference remains visible. There is at most one snapshot per owner, account,
  and date. The final confirmed end-of-day cutoff snapshot
  anchors `Account.opening_balance`/`Account.opening_date`; transactions dated
  on or before it are not applied again to the live balance.

## MySQL Storage Conventions

- Entity IDs and `owner_id` values are `BIGINT UNSIGNED`; generated entity IDs
  are auto-incrementing. Foreign keys to owners and related records use
  `ON DELETE RESTRICT`.
- IDR values use `DECIMAL(20,0)`. Account/snapshot balances and salary
  components may be signed; transaction, income, and planned line-item amounts
  are non-negative magnitudes, with application validation rejecting zero
  cash-movement transactions. Calendar dates use `DATE`; `year_month` and
  `earning_period` use `CHAR(7)` in `YYYY-MM` form; audit timestamps use
  `DATETIME`.
- `User.email` is required, at most 254 ASCII characters, and unique without
  case sensitivity. `User.status` is `active` or `disabled`, defaulting to
  `active`.
- `UserProfile.password_hash` stores only a secure password hash;
  `password_updated_at` records successful changes. New passwords require at
  least 12 characters with no composition rules; successful changes invalidate
  all sessions.
- `ProfilePhoto.mime_type` is limited to `image/jpeg`, `image/png`, or
  `image/webp`; `size_bytes` is at most 5,242,880. Photo storage remains
  private.
- `Account.name` is required and at most 120 characters; `provider` is
  nullable and at most 120; `account_type` is `bank`, `cash`, `card`, or
  `digital_wallet`; `identifier_masked` is nullable and at most 64; `status` is
  `active` or `archived`, defaulting to `active`. `seed_account_key` is
  nullable ASCII up to 100 characters and unique per owner. For bank and
  digital-wallet accounts, `identifier_masked` contains only a
  non-identifying label or masked suffix, not a full identifier.
- `MonthlyBudget.status` is `draft`, `active`, or `archived`, defaulting to
  `active`.
  `BudgetLineItem.name` is required and at most 120 characters;
  `category` is required and at most 80; `planned_amount` is unsigned; and
  `seed_source_key` is nullable ASCII up to 191 characters with
  `seed_payload_hash` as nullable 64-character ASCII.
- `IncomeSource.name` is required and at most 120 characters; status is
  `active` or `inactive`, defaulting to `active`, and names are unique per
  owner.
- `BillSeries.name` is required and at most 120 characters; `category` is
  required and at most 100; recurrence is `monthly`, `quarterly`, or `yearly`;
  status is `active`, `paused`, or `inactive`; `anchor_day` is 1-31 and both
  due dates are valid calendar dates.
- `Bill.name` is required and at most 120 characters; `category` is required
  and at most 100; recurrence is `one_time`, `monthly`, `quarterly`, or
  `yearly`; status is `scheduled`, `unpaid`, or `paid`. `actual_amount` is
  nullable unsigned IDR with `DECIMAL(20,0)` precision; `paid_date`,
  `payment_account_id`, `payment_method`, and `transaction_id` are nullable
  until settlement. `payment_method` is nullable and at most 120 characters.
  `transaction_id` is unique per owner and `series_id`, account, and
  transaction foreign keys are owner-scoped.
- `Transaction.transaction_type` is `income`, `expense`, `transfer`, or
  `card_payment`; `status` is `posted` or `void`, defaulting to `posted`;
  amount is unsigned;
  `date` is required; `category` is required and at most 100; `source_name` is
  nullable and at most 200; notes are nullable text. Seed keys use the same
  nullable ASCII-191 and ASCII-64 hash conventions.
- `IncomeRecord.income_type` is `salary` or `other`; amount is unsigned;
  `earning_period` is required `YYYY-MM`; received date and `source_id` are
  nullable; source name is nullable and at most 200; fiscal year and quarter
  are nullable, with quarter limited to 1-4. Its seed-key constraints match
  `Transaction`.
- `SalaryComponent.component_type` is required and at most 60 characters;
  amount is signed; notes are nullable text. Its seed-key constraints match
  `Transaction`.
- `BalanceSnapshot.snapshot_date` and `reported_balance` are required;
  `calculated_balance` and `difference` are nullable signed IDR values;
  `review_status` is required and at most 32 characters, defaulting to
  `unreviewed`. Its seed-key constraints match `Transaction`.
- `RentalTenant.alias` is nullable and non-identifying; no contact or free-text
  note fields are stored.
- `RentalVacancy.start_date` is required; `end_date` is nullable. Both are
  inclusive calendar dates, and the end cannot precede the start. Reject an
  interval overlapping an active lease on the same property.
- `GoalProgressEntry.date` and `amount` are required; `transaction_id` is
  nullable. `amount` uses exact `DECIMAL(20,0)` IDR storage. The goal,
  optional transaction, and entry must belong to the same owner.

The nullable `seed_source_key` and `seed_payload_hash` fields on canonical
seedable records are populated only by the private external SQL seed. Enforce a
unique key on `(owner_id, seed_source_key)` for each seeded record table. The
source key is deterministic from a stable source namespace, canonical record
type, worksheet identity, and stable source-row identity; it must not rely only
on the workbook filename. The payload hash detects changed source content under
an existing key. Re-running an identical seed is a no-op; a key collision with
a different payload is a reported conflict, never a silent update.

The external preparation maps all records to an explicit existing `owner_id`
and `Account.id` using `seed_account_key`. This application has a user-owner
model and no separate household entity; introducing household ownership would
require an explicit scope decision.

### PayslipReview

- `id`, `owner_id`, nullable `salary_record_id`
- nullable `file_name`, nullable `file_hash`, nullable `source_file_reference`,
  `source_retention_choice`
- `extraction_status`; nullable JSON `extracted_fields`, `line_items`,
  `reviewed_fields`, `confidence_by_field`, `unknown_fields`, `corrections`
- `approval_status`, `source_status`, nullable `source_text_reference`,
  `created_at`, `draft_expires_at`
- `approved_at`, nullable `retention_expires_at`
- `extraction_status` values: `uploaded`, `extracting`, `extracted`,
  `unavailable`, `failed`.
- `approval_status` values: `pending`, `approved`, `rejected`, `expired`.
- `source_status` values: `temporary`, `retained`, `delete_pending`, `deleted`.
- `source_retention_choice` defaults to `delete`; `retain` requires explicit
  owner opt-in. `file_hash` is a SHA-256 hex digest. File references are
  opaque storage references, never filesystem paths or web-accessible URLs.
- User-visible review states are derived: `awaiting_extraction` for uploaded
  or extracting reviews; `needs_review` for extracted/pending reviews;
  `extraction_unavailable` and `extraction_failed` for failed local processing;
  and `approved`, `rejected`, or `expired` from `approval_status`.
- Every review belongs to exactly one `User.id`. All repository lookups and
  mutations require the authenticated `owner_id`. A nullable salary link is
  unique (`UNIQUE(salary_record_id)`) and must refer to an income record with
  the same owner; enforce the owner-scoped relationship in the migration and
  atomic approval operation.
- A new review has `approval_status=pending`, `source_status=temporary`, and
  `draft_expires_at=created_at + 24 hours`. At expiry, mark it expired and
  purge its original, extracted text, and rasterized intermediates. For a
  pending review, the deadline is authoritative: owner-scoped reads, edits, and
  approval check `now >= draft_expires_at` in application logic, irrespective
  of cleanup status. An expired pending review is immediately non-readable as
  a draft, non-editable, and non-approvable. When an access triggers expiry,
  the same operation marks it expired and scrubs its database payload before
  returning. An already approved review remains retryable through its saved
  salary link, regardless of the draft deadline. The scheduler sweeps
  unattended expired rows and performs file deletion/retries; it does not
  determine whether a review is still valid.
- Expiry scrubs `file_name`, `file_hash`, `extracted_fields`, `line_items`,
  `reviewed_fields`, `confidence_by_field`, `unknown_fields`, `corrections`,
  and `source_text_reference`. Keep only the owner/id, expired status, expiry
  and lifecycle timestamps, retention choice, and the opaque
  `source_file_reference` only while needed to retry original-file removal.
  Never create a `salary_record_id` for an expired draft. Clear the source-file
  reference after successful deletion; failed removal sets
  `source_status=delete_pending`.
- Approval requires explicit owner confirmation after reviewing/correcting
  values. Lock the review and in one database transaction create
  salary/components, set `salary_record_id`, mark it approved, and scrub the
  draft payload. A repeated or concurrent approval returns the existing linked
  salary record without creating another. Extraction failure/unavailability
  never creates salary records.
- Store original files, extracted text, and rasterized intermediates privately
  outside the web root. Preserve source evidence through review. On approval,
  purge extracted text and intermediates and clear `source_text_reference`,
  `extracted_fields`, `line_items`, `reviewed_fields`, `confidence_by_field`,
  `unknown_fields`, `corrections`, `file_name`, and `file_hash`. Keep the
  approved salary/components and `salary_record_id` link for idempotent
  approval retries. Delete the original unless the owner opted in to retention.
  For opt-in, keep only the opaque `source_file_reference`, set
  `source_status=retained`, and set
  `retention_expires_at=approved_at + 30 days`; owner-requested deletion may
  happen sooner. After deletion, clear `source_file_reference`; set
  `source_status=deleted`, or `delete_pending` when removal must be retried.
  `retention_expires_at` is null when retention is not selected.
- Keep only meaningful extractor-native field scores in
  `confidence_by_field`; a missing score remains null/unscored. Flag scores
  below 90%, as well as missing, unknown, ambiguous, or unscored fields. Never
  invent a score. No payslip or extracted text is sent to a third party and no
  network fallback is allowed. Credentials and unrelated document metadata are
  not retained.

### ConsumptionRecord

- `id`, `owner_id`, `category`, `date`, `period`, `amount`, `quantity`, `unit`
- `transaction_id`, `bill_id`, `source_name`, `notes`
- Categories: electricity, water, phone_mobile, internet, household, and
  vehicle_fuel_maintenance.
- Validation: quantity and unit are optional; quantities are compared only
  when units are compatible. A consumption record is an analytic detail, not
  an additional cash movement; its amount links to at most one underlying
  expense/transaction or bill settlement.

### RentalProperty

- `id`, `owner_id`, `property_type`, `name`, `occupancy_status`, `notes`
- Property types: house or apartment.
- Initial scope supports one house and one apartment; expansion remains an
  explicit future decision.
- Validation: rental records are private and owner-scoped; occupancy periods
  cannot imply received rent without a payment record.

### RentalTenant

- `id`, `owner_id`, `alias`
- Validation: `alias` is optional and non-identifying. Contact details and
  free-text tenant notes are out of scope. The user may clear/anonymize the
  alias at any time while non-identifying lease and financial history remains;
  no automatic retention period applies.

### RentalVacancy

- `id`, `owner_id`, `property_id`, `start_date`, `end_date`
- Validation: start and supplied end dates are inclusive; `end_date` may be
  null for an ongoing vacancy and cannot precede `start_date`. A vacancy period
  must not overlap an active lease, including either inclusive boundary.

### RentalLease

- `id`, `owner_id`, `property_id`, `tenant_id`, `start_date`, `end_date`
- `rent_amount`, `payment_frequency`, `status`, `notes`
- Validation: tenant and property must share the owner; lease periods and
  inactive/ended status preserve prior rental history.

### RentalCharge

- `id`, `owner_id`, `property_id`, `lease_id`, `due_date`, `amount_due`
- `paid_amount`, `paid_date`, `status`, `income_record_id`, `transaction_id`
- Validation: due, paid, and outstanding amounts remain separate; partial and
  late payments retain both due and receipt periods. Linked income/transaction
  rows represent the cash movement once.
- Each installment is represented by a separate owner- and property-scoped
  rental payment with its own amount, received date, and canonical income and
  transaction links. `paid_amount` and `paid_date` summarize the installments;
  period reports use the individual installment dates, not the summary date.
- The charge's `income_record_id` and `transaction_id` summarize its links only
  when it has exactly one installment; otherwise both are null. The individual
  installment links remain authoritative.
- Reject an installment above the remaining outstanding amount. Advance rent
  is recorded against a separate charge.
- A paid installment without an existing canonical income/expense link creates
  and links the corresponding canonical income record and movement. For a new
  movement, the owner selects an account or explicitly leaves it unallocated;
  warn that an unallocated movement does not change an account balance.

### RentalDeposit

- `id`, `owner_id`, `property_id`, `lease_id`, `amount`, `received_date`
- `refunded_amount`, `refunded_date`, `status`, `transaction_id`, `notes`
- Validation: refundable deposits are not rental income; receipts/refunds link
  to their underlying account movements without duplicate totals.
- Deposit receipt and refund movements are separate owner- and property-scoped
  records with individual dates, amounts, directions, and transaction links.
  The existing `transaction_id` is not used as a substitute for both distinct
  movements. Deposit receipts and refunds remain liabilities, not rent income.
- The deposit's `transaction_id` summarizes its link only when it has exactly
  one receipt or refund movement; otherwise it is null. Movement links remain
  authoritative.
- Deposit receipts and refunds change account balances and general net cash
  flow, but are classified separately from income and expenses and excluded
  from rental net cash flow.
- A pending deposit without receipt, refund, or linked movement may be
  corrected or cancelled; cancellation preserves the record and prevents
  subsequent movements.

### RentalCost

- `id`, `owner_id`, `property_id`, `category`, `amount`, `incurred_date`
- `paid_date`, `transaction_id`, `bill_id`, `notes`
- Validation: cost date and payment date remain distinct when supplied; linked
  expense/transaction or bill settlement is counted once in general and rental
  reports.
- A paid cost without an existing expense/transaction or bill-settlement link
  creates and links the corresponding canonical expense movement. For a new
  movement, the owner selects an account or explicitly leaves it unallocated;
  warn that an unallocated movement does not change an account balance.
- Shared costs have explicit owner-scoped per-property allocations. Their sum
  cannot exceed the underlying cost; any remainder is outside the rental
  properties. Allocations share one canonical expense movement, and each
  property's cash flow includes only its allocation.
- When a linked unpaid bill is settled, update the rental cost to the actual
  settlement amount atomically. Reject settlement if existing allocations
  exceed that amount; the bill, expense, and rental cost remain unchanged.

### ZakatEstimate

- `id`, `owner_id`, `period`, `source_breakdown`, `assumptions`
- `formula`, `result`, `prior_payments_applied`, `status`
- Assumptions include rate, eligible source, timing, threshold, deductions,
  and custom percentage. Salary defaults to 2.5%; rental defaults to 5%.
- Validation: no estimate without a selected source and rate.
- Estimation uses a calendar month and the selected earning-period or
  receipt-date basis. Group non-rental income records by their saved or
  explicitly assigned source ID, and rental income by property. Count each
  linked rental income record once, not again as a rental movement.
- Records without an identifiable source are excluded until explicitly
  assigned for estimation. Estimate-only assignments do not change income
  records or their audit history. Conflicting rental property links cannot be
  estimated until resolved.
- Per selected source, sum its records, subtract its configured deduction
  with a zero floor; when the net meets its configured threshold, apply its
  selected rate and round to whole rupiah. Sum the individually rounded
  results.
- Apply same-owner zakat contributions dated in the month through today, not
  other giving. One estimate per owner and month is current; prior estimates
  remain as superseded snapshots. Current paid and remaining values are
  recalculated from actual contributions.

### Contribution

- `id`, `owner_id`, `category`, `amount`, `date`, `account_id`, `transaction_id`
- `payment_method`, `recipient`, `notes`
- Categories include zakat, infaq, sadaqah, waqf, and other giving.
- Validation: actual contributions are separate from estimates and link to
  their underlying transaction when represented in the account ledger.
- Phase 13 accepts either a matching existing same-owner posted expense or a
  newly created expense with an explicit account or unallocated choice. A
  contribution-created movement is distinguished from a pre-existing link.
  Correcting/deleting a contribution can update/void its own unshared
  movement; a pre-existing movement remains unchanged and incompatible
  financial corrections are rejected.
- Contribution corrections and deletions retain minimal owner-scoped financial
  before/after audit context, excluding recipients and free-text notes.
  General correction/deletion for other record types remains required and is
  not completed by the contribution-specific implementation.
- Until Phase 14 supplies estimate records and matching rules, the application
  displays actual giving separately and marks estimate/remaining unavailable.

### Goal

- `id`, `owner_id`, `name`, `target_amount`, `target_date`, `status`
- `progress_entries`: dated `GoalProgressEntry` records.
- State transitions: active -> archived; archive preserves history.
- Progress may exceed the target; remaining is then zero. Archived goals cannot
  be edited or receive new progress. Existing progress entries may still be
  corrected or deleted under their separate rules.

### GoalProgressEntry

- `id`, `owner_id`, `goal_id`, `date`, `amount`, `transaction_id`
- Validation: each entry belongs to a goal with the same owner, records an IDR
  amount, and may reference an existing transaction owned by the same user.
  The optional transaction reference is informational and does not create,
  alter, or count a cash movement a second time.
  A transaction may be referenced by multiple entries or goals.
- Owner-scoped corrections to an entry change its date and amount without
  changing the transaction reference. Deletion removes the entry, not its
  transaction. Both retain minimal financial audit context atomically.

### Correction and deletion decisions

- Manual salary corrections update the income and affected components together
  and require a reconciled breakdown. Approved payslip data and its review link
  remain unchanged; amount, date, component changes and voiding are blocked
  until a re-review or supersession workflow exists. Rental-linked income
  cannot be voided or changed in ways that affect its reconciliation. Linked
  ledger movements are preserved; conflicting edits and voiding are blocked.
  Eligible income without those dependencies may be voided with its components
  retained as history and excluded from active income totals. Income currently
  uses the unapplied `013_income_void_status.sql` state.
- Unpaid bills may be corrected or cancelled only when unlinked, with history
  retained; a rental-cost link blocks cancellation. Settlement deletion is
  blocked. Changing settled payment facts requires an existing workflow that
  proves expense origin, checks all dependents, and updates them atomically;
  otherwise it is blocked. Bills are not hard-deleted.
  Cancellation uses the unapplied `014_bill_cancellation_status.sql`;
  settled-bill reconciliation remains unimplemented.
- Rental property archival requires no active leases, outstanding charges,
  unsettled deposits or unresolved allocations. Leases end without erasing
  prior obligations or receipts. Unpaid, unallocated, unlinked rental charges
  and costs may be cancelled; posted or allocated movements and received
  deposits require specific reconciliation or reversal and are not deleted.
  Existing tenant, lease and financial-history retention rules still apply.
  Rental movement origin is not currently recorded.
  `015_rental_property_archive.sql` drafts the property archive and rental-cost
  cancellation states. Unpaid charge cancellation uses the existing charge
  status. These changes and their database behavior require verification.
- Budgets may be archived and line items retired without deleting linked actual
  transactions or their associations. Archived budgets are read-only and
  cannot receive new transaction assignments. Retired lines remain in
  planned/actual/variance totals and cannot receive new assignments.
  `BudgetLineItem.status` is `active` or `retired`, defaulting to `active`;
  this state requires the unapplied `012_budget_line_retirement.sql`.
- Goal archival preserves all entries and transaction references. Archived
  goals cannot be edited or receive new progress, but existing entry
  corrections and deletions remain separately available.
- Account archival preserves transactions, snapshots and the opening anchor,
  including seeded cutover semantics and historical balance calculations.
  Archived accounts cannot be selected for new movements or snapshots. Any
  represented pending dependency must be reassigned before archival; the
  current unpaid-bill schema cannot store a payment-account assignment.

### ReportPeriod

- `id`, `owner_id`, `period_type`, `start_date`, `end_date`, `date_basis`,
  `income_basis`, `bill_basis`
- `period_type`: monthly, range, or annual. Monthly periods begin on the first
  day and end on the last day of one calendar month; annual periods run from
  January 1 through December 31; custom range endpoints are inclusive and
  ordered.
- `date_basis` is `source_specific`: transaction date for posted cash
  movements, budget month for planned/linked actual amounts, and snapshot date
  for balances. `income_basis` selects `earning_period` or `received_date`;
  `bill_basis` selects `due_date` or `payment_date`.
- A saved report selection is unique per owner, period type, date bounds, and
  source-specific income/bill selectors. Every report and drill-down query is
  owner-scoped.
- The current Bill model has no due-amount field. Due-date reports can count
  matching bills but must not invent an IDR amount; payment-date reports sum
  saved `actual_amount` values for paid bills.
- Rental reports distinguish rent due date from receipt date and cost-incurred
  date from payment date; consumption reports expose period and compatible unit.
- Cutover reconciliation reports the account cutoff date, reference balance,
  application-computed balance, difference, and unresolved source rows by
  account. Historical snapshots use the prior confirmed snapshot as the
  calculation anchor. If that anchor is absent, the history is underdetermined;
  a matching balance is not evidence that all historical activity is present.

## Relationships

- One owner has many budgets, bills, income records, accounts, transactions,
  snapshots, payslip reviews, consumption records, rental properties and
  vacancies, estimates, contributions, goals and goal-progress entries, and
  profile photos.
- Every `owner_id` references `User.id`; a user has one profile.
- A monthly budget has named `BudgetLineItem` records; actual values reference
  their underlying `Transaction` records.
- One user profile belongs to one owner and may reference one active photo.
- A salary income record has many salary components.
- A transaction may reference one account or two accounts for a transfer.
- A balance snapshot belongs to one account.
- A payslip review may create one same-owner salary record and its components
  only after approval. The unique review-to-salary link is saved atomically
  with the salary and components; retained originals remain optional and
  private.
- A consumption record and rental charge/deposit/cost may reference a canonical
  cash-movement record; reports count that movement once across all views.
- A rental property has leases, vacancy periods, charges, deposits, and costs;
  each lease may reference a tenant, and tenant/property ownership must match.
- A vacancy period belongs to one owner and property and cannot overlap an
  active lease on that property.
- A zakat estimate references selected income records and prior contributions.
- A goal has many dated `GoalProgressEntry` records. A progress entry may
  reference an existing same-owner transaction but never represents a second
  cash movement.
- A profile photo belongs to one owner and is never exposed through a public
  URL.

## Required Consistency Rules

- Monetary values use exact decimal arithmetic; percentage calculations round
  to the nearest whole rupiah, with exact half-rupiah ties rounded away from
  zero. Money inputs and intermediate values are never converted to floats.
- IDR monetary values use `DECIMAL(20,0)` storage and positive whole-rupiah
  magnitudes; income/expense/transfer direction determines signed balance
  effects. Calendar dates use MySQL `DATE` values; month identifiers use
  `YYYY-MM`. A snapshot is an end-of-day balance: transactions dated after the
  prior snapshot through the target snapshot date are included.
- Corrections and deletions update reports consistently.
- Report totals are derived from saved records and expose their date basis.
- A transfer or card payment is classified once and is not double counted.
- Actuals, planned values, estimates, and paid contributions remain distinct.
- Profile-photo files and password hashes are private and never placed in
  routine logs or public URLs.
- Account identifiers are masked before storage and credential fields are
  rejected; only a non-identifying label or masked suffix is accepted, never a
  full identifier.
- Profile photos are limited to JPEG, PNG, or WebP and 5 MiB; password changes
  require a current password, matching confirmation, a 12-character minimum,
  and invalidate all sessions after success.
- A tenant alias is optional and user-removable; clearing it preserves
  non-identifying lease and financial history, with no automatic retention
  period.
- Historical plans, actuals, salary, and snapshots are saved as the same
  canonical entities used by live entry; plans, forecasts, subtotals, and
  snapshots never become cash expenses or transactions.
- Cutover balances anchor account calculations at an explicit date; only
  posted transactions strictly after the anchor affect the post-cutover
  balance. Historical transactions already reflected in that balance do not
  affect it a second time.
- Seed source keys and payload hashes make the external SQL seed rerunnable
  without duplicate rows or silent replacement. Ambiguous transfers,
  duplicates, missing dates/account mappings, and unexplained balance
  differences remain unresolved until reviewed; no balancing entries are
  invented.
- Payslip source content and extracted values are private, user-reviewed, and
  never transmitted to a third party. Originals and extracted material are
  stored outside the web root and follow the 24-hour draft expiry and
  post-approval retention rules above.
- Rental deposits are liabilities rather than rental income. Rental net cash
  flow uses actual rent received less unique linked costs for the selected
  period; general net cash flow also includes deposit receipts and refunds.
