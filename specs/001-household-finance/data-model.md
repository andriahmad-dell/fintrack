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

- `id`, `owner_id`, `name`, `account_type`, `opening_balance`, `opening_date`
- Account types: bank, cash, or card.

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
- State transitions: uploaded -> previewed -> reviewed -> approved/cancelled.
- Validation: no records are saved until approval; approved batch is atomic.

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

## Relationships

- One owner has many budgets, bills, income records, accounts, transactions,
  snapshots, import batches, estimates, contributions, and goals.
- A salary income record has many salary components.
- A transaction may reference one account or two accounts for a transfer.
- A balance snapshot belongs to one account.
- An import batch approves many source rows but does not replace source context.
- A zakat estimate references selected income records and prior contributions.
- A goal has many dated contribution entries.

## Required Consistency Rules

- Monetary values use exact decimal arithmetic and a defined IDR rounding rule.
- Corrections and deletions update reports consistently.
- Report totals are derived from saved records and expose their date basis.
- A transfer or card payment is classified once and is not double counted.
- Actuals, planned values, estimates, and paid contributions remain distinct.
