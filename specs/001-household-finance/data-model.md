# Data Model

## Ownership and Privacy

Every mutable record belongs to one authenticated user. Authorization is
performed on the server for every read and write. Sensitive values are never
placed in URLs or routine logs.

## Entities

### MonthlyBudget

- `id`, `owner_id`, `year_month`, `status`
- `line_items`: named planned line items with category and IDR amount
- `actual_values`: separate actual amounts linked to a line item or record
- Validation: one budget per owner and year/month; no planned amount overwrite
  when actuals change.

### Bill

- `id`, `owner_id`, `name`, `category`, `recurrence`, `status`
- `due_date`, `paid_date`, `actual_amount`, `payment_account_id`
- `payment_method`, `notes`
- State transitions: scheduled -> unpaid/overdue -> paid; recurring bills may
  be changed, paused, or inactive without deleting history.

### IncomeRecord

- `id`, `owner_id`, `income_type`, `source_id`, `amount`
- `earning_period`, `received_date`, `source_name`, `notes`
- `fiscal_year`, `fiscal_quarter` when supplied
- Salary records link to one or more `SalaryComponent` records.

### SalaryComponent

- `id`, `owner_id`, `income_record_id`, `component_type`, `amount`, `notes`
- Component types include base salary, commission, allowances, bonus, claims,
  benefits, tax allowance, employee/employer contributions, income tax,
  deductions, and take-home pay.
- Validation: component values may be zero or signed where supported; a
  mismatch between components and take-home pay is flagged, not corrected.

### Account

- `id`, `owner_id`, `name`, `provider`, `account_type`, `identifier_masked`
- `opening_balance`, `opening_date`, `status`
- Account types: bank, cash, card, or digital_wallet.
- Validation: bank and digital-wallet accounts require a safe masked identifier;
  no full identifier, banking password, PIN, or full payment credential is
  stored.

### UserProfile

- `id`, `owner_id`, `display_name`, `photo_reference`, `photo_status`
- `password_hash`, `password_updated_at`
- Validation: password values are stored only as a secure hash; profile-photo
  references are private and never exposed as public URLs.

### ProfilePhoto

- `id`, `owner_id`, `storage_key`, `mime_type`, `size_bytes`, `checksum`
- `status`
- Validation: only approved image files are accepted; exact formats and size
  limit remain a planning decision. Unsafe metadata and executable content
  are rejected.

### Transaction

- `id`, `owner_id`, `transaction_type`, `amount`, `date`, `category`
- `account_id`, `counter_account_id`, `source_name`, `notes`
- Types: income, expense, transfer, and card payment.
- Validation: transfers use two accounts; card payments are not also expense
  records when their underlying purchases are present.

### BalanceSnapshot

- `id`, `owner_id`, `account_id`, `snapshot_date`, `reported_balance`
- `calculated_balance`, `difference`, `review_status`
- Validation: exact reconciliation; any non-zero difference remains visible.

### ImportBatch

- `id`, `owner_id`, `file_name`, `file_hash`, `mapping`, `preview`, `status`
- `approved_rows`, `skipped_rows`, `source_context`
- `import_purpose`, `period_coverage`, `reconciliation`, `approval_timestamp`
- State transitions: uploaded -> previewed -> reviewed -> approved/cancelled.
- Validation: no records are saved until approval; approved batch is atomic.
  Historical bootstrap batches are one-time sources; file and row fingerprints
  support duplicate protection even when a file is renamed. Reconciliation
  compares source and target values by period and record type; differences
  remain visible and require resolution or explicit documented acceptance.

### PayslipReview

- `id`, `owner_id`, `file_name`, `file_hash`, `source_retention_choice`
- `extraction_status`, `extracted_fields`, `line_items`, `reviewed_fields`
- `confidence_by_field`, `unknown_fields`, `corrections`, `approval_status`
- `source_text_reference`, `created_at`, `approved_at`, `retention_expires_at`
- State transitions: uploaded -> extracted -> needs_review -> approved/rejected
  -> source_retained/source_deleted.
- Validation: extracted content is untrusted; low-confidence and unknown fields
  require review; no salary record is created before explicit approval.
  Original document retention is optional and separate from saved salary data.
  Third-party transmission is prohibited unless an explicit provider and
  privacy decision has been recorded. Credentials, passwords, and unrelated
  document metadata are not retained.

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

- `id`, `owner_id`, `display_name`, `contact_reference`, `notes`
- Validation: tenant data is limited to fields approved during planning; no
  sensitive identity documents are required by the current scope.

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

### RentalDeposit

- `id`, `owner_id`, `property_id`, `lease_id`, `amount`, `received_date`
- `refunded_amount`, `refunded_date`, `status`, `transaction_id`, `notes`
- Validation: refundable deposits are not rental income; receipts/refunds link
  to their underlying account movements without duplicate totals.

### RentalCost

- `id`, `owner_id`, `property_id`, `category`, `amount`, `incurred_date`
- `paid_date`, `transaction_id`, `bill_id`, `notes`
- Validation: cost date and payment date remain distinct when supplied; linked
  expense/transaction or bill settlement is counted once in general and rental
  reports.

### ZakatEstimate

- `id`, `owner_id`, `period`, `source_breakdown`, `assumptions`
- `formula`, `result`, `prior_payments_applied`, `status`
- Assumptions include rate, eligible source, timing, threshold, deductions,
  and custom percentage. Salary defaults to 2.5%; rental defaults to 5%.
- Validation: no estimate without a selected source and rate.

### Contribution

- `id`, `owner_id`, `category`, `amount`, `date`, `account_id`
- `payment_method`, `recipient`, `notes`
- Categories include zakat, infaq, sadaqah, waqf, and other giving.
- Validation: actual contributions are separate from estimates.

### Goal

- `id`, `owner_id`, `name`, `target_amount`, `target_date`, `status`
- `contributions`: dated progress entries.
- State transitions: active -> archived; archive preserves history.

### ReportPeriod

- `id`, `owner_id`, `period_type`, `start_date`, `end_date`, `date_basis`
- Date bases: due date, payment date, earning period, received date, or
  snapshot date.
- Rental reports distinguish rent due date from receipt date and cost-incurred
  date from payment date; consumption reports expose period and compatible unit.

## Relationships

- One owner has many budgets, bills, income records, accounts, transactions,
  snapshots, import batches, payslip reviews, consumption records, rental
  properties, estimates, contributions, goals, and profile photos.
- One user profile belongs to one owner and may reference one active photo.
- A salary income record has many salary components.
- A transaction may reference one account or two accounts for a transfer.
- A balance snapshot belongs to one account.
- An import batch approves many source rows but does not replace source context.
- A payslip review may create one salary record and its components only after
  approval; retained originals remain optional and private.
- A consumption record and rental charge/deposit/cost may reference a canonical
  cash-movement record; reports count that movement once across all views.
- A rental property has leases, charges, deposits, and costs; each lease may
  reference a tenant, and tenant/property ownership must match.
- A zakat estimate references selected income records and prior contributions.
- A goal has many dated contribution entries.
- A profile photo belongs to one owner and is never exposed through a public
  URL.

## Required Consistency Rules

- Monetary values use exact decimal arithmetic and a defined IDR rounding rule.
- Corrections and deletions update reports consistently.
- Report totals are derived from saved records and expose their date basis.
- A transfer or card payment is classified once and is not double counted.
- Actuals, planned values, estimates, and paid contributions remain distinct.
- Profile-photo files and password hashes are private and never placed in
  routine logs or public URLs.
- Account identifiers are masked before storage and credential fields are
  rejected.
- Historical workbook plans, actuals, salary, and snapshots retain distinct
  semantics; a plan or snapshot never becomes a cash expense or transaction.
- Payslip source content and extracted values are private, user-reviewed, and
  never transmitted to a third party without an explicit decision.
- Rental deposits are liabilities rather than rental income, and net cash flow
  uses actual rent received less unique linked costs for the selected period.
