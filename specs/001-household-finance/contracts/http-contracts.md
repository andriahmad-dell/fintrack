# HTTP Contract Outline

These contracts describe user-visible behavior and validation outcomes without
selecting a framework or implementation language. All requests require
authentication and server-side ownership authorization.

## Common Rules

- All monetary values are exact IDR amounts with explicit currency.
- Errors identify the field or row and never expose private data.
- State-changing requests require authorization and request protection.
- Read responses include the reporting period or date basis when relevant.

## Budgets and Bills

- `GET /budgets?year_month=YYYY-MM` reviews the selected month's planned,
  actual, and variance values.
- `POST /budgets` creates a monthly budget and planned line items. A second
  budget for the same owner and month returns HTTP 409 with an error associated
  with `year_month`; the existing budget remains unchanged.
- `PUT /budgets/{id}` edits planned values without changing actual values.

Budget actuals are derived only from posted, same-owner expense transactions
linked to the line item and dated within its `year_month`. Void transactions
and other transaction types are excluded. Variance is `planned_amount -
actual_amount`: a positive result is under budget and a negative result is
over budget. A zero planned amount with non-zero actuals is valid.

- `GET /bills?month=YYYY-MM` lists bills due in the selected month and bills
  paid in that month. A cross-month settlement retains both dates; the linked
  transaction belongs to the payment month only.
- `POST /bills` creates a one-time Bill occurrence with name, category, and due
  date. It does not require `paid_date` or `actual_amount`.
- `POST /bill-series` creates an active recurring series with name, category,
  cadence (`monthly`, `quarterly`, or `yearly`), and first due date. It does not
  create an occurrence.
- `POST /bill-series/{id}/occurrences` explicitly approves and creates exactly
  the series' next Bill occurrence and requires `expected_due_date` to match
  the currently displayed `BillSeries.next_due_date`.
  Repeated or concurrent approvals for the same due date cannot create a
  duplicate occurrence. No background scheduler creates bills.
- `PUT /bill-series/{id}` changes the schedule for future occurrences without
  rewriting existing Bills. A supplied `next_due_date` overrides the next
  occurrence only; later occurrences retain the series' original anchor date
  and day.
  `POST /bill-series/{id}/status` activates, pauses, or inactivates a series;
  paused/inactive series cannot create occurrences, and their existing Bills
  remain available and settleable.
- `POST /bills/{id}/settlements` requires an actual IDR amount and paid date;
  payment account, method, and settlement notes may be supplied. Settlement
  atomically creates one same-owner posted expense transaction and links it to
  the Bill. Settlement notes are stored on that transaction. Due date and
  original Bill notes are preserved. A duplicate settlement returns HTTP 409
  and creates no additional transaction. A supplied payment account must
  belong to the authenticated owner.

An unpaid occurrence past its due date is shown as overdue without changing its
stored due date. Overdue is derived from the review date. In a monthly,
quarterly, or yearly schedule, a target month lacking the anchor day uses that
month's final day while retaining the original anchor day for later occurrences.
Bill payment summaries reference, but never count, a second cash movement.

## Income and Accounts

- `GET /salary?earning_period=YYYY-MM` reviews salary records and components
  for the selected earning period.
- `POST /income` creates a salary summary with exact IDR amount and period
  metadata; an optional `components` list can be saved atomically with it.
- `POST /income/{id}/components` adds salary components.
- Salary reconciliation sums supplied non-take-home component amounts as
  signed and compares the result with the salary summary amount. Any mismatch
  is flagged for review; neither value is changed. With no non-take-home
  components, the sum-based comparison is unavailable.
- `POST /accounts` creates a bank, cash, card, or digital-wallet account.
- `POST /accounts/{id}/snapshots` adds a dated balance snapshot.
- `POST /transactions` creates income, expense, transfer, or card payment.

Bank and digital-wallet account requests accept only a provider/name and a
non-identifying label or masked suffix. The full identifier is never requested
or stored. Requests containing a full identifier, banking password, PIN, or
full payment credential are rejected.

## Historical Seed Boundary and Payslip Review

Historical workbooks are transformed outside the application into a private,
rerunnable SQL seed targeting the canonical MySQL schema. This setup procedure
has no application routes, upload UI, parser, mapping/preview flow, importer
permissions, or administrator import interface. Seeded and live records use
the same domain model.

The seed assigns the intended owner and explicit canonical account for each
record, uses stable per-record source keys and payload hashes, and reports
conflicting source keys rather than silently updating existing records. It
remains private and outside Git, fixtures, CI logs, and web-accessible paths.

Cutover uses a confirmed end-of-day balance and explicit cutoff date per
account. The live application balance calculation anchors at that opening
balance and applies only posted transactions dated strictly after the cutoff.
Historical snapshot intervals use the prior confirmed snapshot plus posted,
mapped transactions through the target snapshot's end-of-day. If there is no
prior confirmed balance, the interval is underdetermined and remains unresolved.
Reconciliation reports the cutoff, reference and computed balances, difference,
and unresolved rows by account. Matching balances do not prove complete
history; no balancing entries are invented.

- `POST /payslips` accepts an authenticated multipart PDF, JPEG/JPG, or PNG
  upload up to 10 MB; PDFs are limited to five pages. HEIC is unsupported.
  Read embedded PDF text locally first; rasterize scanned PDFs locally and use
  Tesseract with `eng`/`ind` for scans and images. Accept
  `source_retention_choice=retain` only as explicit opt-in; default to `delete`.
  Store a private draft and return its review ID, derived review state, and
  extraction status. An unsupported file returns `422`; an unavailable local
  extractor returns an explicit unavailable state without saving salary.
  When production capability gates are not verified, uploads are disabled and
  the route returns `503`; manual salary entry remains available.
- `GET /payslips/{id}/review` returns only the owner's draft, source evidence,
  extracted fields/line items, field scores or explicit unscored/unknown/
  ambiguous flags, corrections, and lifecycle/retention status. At or after
  `draft_expires_at`, a pending review returns `410` with only minimal expired
  state; under the review lock, mark expired and scrub the database payload
  before returning. No draft payload is returned. Expiry is checked by
  application logic, not inferred from whether cleanup has run. An approved
  review returns only its approved state and linked salary identity, never the
  cleared draft payload.
  Only meaningful native field scores are returned; scores below 90% are
  flagged, and missing scores remain explicitly unscored.
- `PUT /payslips/{id}/review` saves only the owner's corrections and reviewed
  field decisions. It cannot approve or create salary records. It checks the
  deadline under the review lock; a pending review at or after its deadline is
  marked expired, its database payload is scrubbed, and the request returns
  `410`.
- `POST /payslips/{id}/approval` requires explicit owner confirmation and
  completed review of values to be saved. Lock the review and atomically save
  the salary, components, unique same-owner salary link, and scrubbed draft
  fields in one database transaction. The first success returns `201` with the
  created salary record; a retry or concurrent request returns `200` with that
  same existing record and creates no duplicates.
  Check for an existing approved link before applying the draft deadline, so
  an already approved review remains retryable after 24 hours. Otherwise, a
  pending review at or after its deadline is marked expired, scrubbed, and
  returns `410`. Invalid, unreviewed, expired, or rejected reviews do not save
  salary records.
- `DELETE /payslips/{id}/source` is owner-scoped and permits deletion before or
  after approval. Return `204` after removal; if file removal fails, persist
  `source_status=delete_pending`, return `503`, and allow owner/cleanup retry.

New reviews begin with `extraction_status=uploaded`,
`approval_status=pending`, `source_status=temporary`, and
`draft_expires_at=created_at + 24 hours`. The derived owner-visible review
states are `awaiting_extraction`, `needs_review`, `extraction_unavailable`,
`extraction_failed`, `approved`, `rejected`, or `expired`. An unavailable/
failed local extractor creates no salary records and does not prevent use of
the separate manual salary workflow.

Store originals, extracted text, and rasterized intermediates outside the web
root. Do not transmit payslips or extracted text to third parties and do not use
a network fallback. On approval, purge extracted text/intermediates and delete
the original by default. Retain the original for 30 days from approval only
when the owner explicitly opts in; allow earlier owner deletion. Expired
unapproved drafts and all their source material are purged after 24 hours.
When expiring or approving, clear `file_name`, `file_hash`, `extracted_fields`,
`line_items`, `reviewed_fields`, `confidence_by_field`, `unknown_fields`,
`corrections`, and `source_text_reference` from the review row. Preserve the
approved salary and `salary_record_id` link for retries. Keep only an opaque
`source_file_reference` while needed for opted-in retention or deletion retry;
clear it after deletion. The cleanup job scrubs unattended expired rows and
retries failed file removal, but its schedule does not determine deadline
validity. Every route and linked record is owner-scoped; cross-owner access is
denied without changing data.

## Consumption and Rental Management

- `POST /consumption` creates a categorized consumption record with optional
  quantity/unit and a link to its underlying expense, bill, or transaction.
- `GET /consumption/reports` returns supported category totals, period
  comparisons, and unit-compatible usage comparisons.
- `POST /rentals/properties` creates a house or apartment record.
- `PATCH /rentals/properties/{property_id}` updates its name, occupancy status,
  or notes without changing its type or history.
- `POST /rentals/tenants` creates an optional non-identifying alias.
- `POST /rentals/{property_id}/leases` creates or updates a tenant lease.
- `POST /rentals/{property_id}/vacancies` records an inclusive vacancy
  interval; an omitted end date means the vacancy is ongoing. Invalid date
  order or overlap with an active lease is rejected.
- `DELETE /rentals/tenants/{tenant_id}/alias` clears the optional
  non-identifying alias on the owner's request, at any time, while preserving
  non-identifying lease and financial history.
- `POST /rentals/{property_id}/charges` records rent due and paid amounts,
  dates, and any linked income/transaction.
- `POST /rentals/{property_id}/charges/{charge_id}/payments` adds an
  installment to an existing charge.
- `POST /rentals/{property_id}/deposits` records a refundable deposit and its
  receipt/refund links.
- `POST /rentals/{property_id}/deposits/{deposit_id}/movements` adds a
  separately dated receipt or refund.
- `POST /rentals/{property_id}/costs` records property operating costs and
  links any underlying bill or expense/transaction.
- `GET /rentals/reports` returns per-property and combined occupancy, rent due,
  rent received, outstanding rent, deposits, costs, and net cash flow. Optional
  `start_date`, `end_date`, and `property_id` query parameters select an
  inclusive period and property; the dates default to the current month.

Rent installments and deposit receipt/refund movements are individually dated
and link independently to their same-owner canonical movements. A paid rent
charge's summary income and transaction links are populated only for exactly
one installment; a deposit's summary transaction link is populated only for
exactly one receipt or refund movement. Otherwise those summary links are null.
Individual movement links remain authoritative. A paid rent
installment or operating cost without an existing canonical link creates and
links the corresponding income/expense record; linked movements are reported
once. Rental payment-period reports use the individual installment dates.
Deposit receipts and refunds are included in general net cash flow as liability
movements, not income or expenses, and excluded from rental net cash flow.
Reject rent payments above the outstanding amount; record advance rent against
a separate charge. When creating a new canonical movement, require the owner's
explicit account selection or explicit unallocated choice, and warn that
unallocated movements do not change an account balance.
For shared costs, accept explicit per-property allocations totaling no more than
the cost; an unallocated remainder may be outside the rental properties. Each
allocation reports against its property while the underlying expense is
counted once in general reports.
When an unpaid linked bill is settled, its rental cost adopts the actual
settlement amount atomically. Reject the settlement if the existing allocations
would exceed that amount, without saving any of its movements.

All consumption and rental operations require authentication and owner-scoped
authorization. A link to an underlying cash movement prevents the same amount
from being counted again in dashboard, consumption, rental, or general reports.
Deposits are not income, and due amounts are not treated as received cash.
Create a charge or deposit before adding its separately dated movements. JSON
writes use `account_id` or boolean `unallocated: true` for a new movement, or
the corresponding existing canonical IDs when linking; never both.
Tenant records contain only an optional non-identifying alias; contact details
and free-text tenant notes are not accepted or stored.

## Profile

- `GET /profile` returns the authenticated user's profile and private-photo
  reference.
- `POST /profile/photo` validates and replaces a profile photo.
- `DELETE /profile/photo` removes the active profile photo.
- `POST /profile/password` re-authenticates and changes the password.

Photo requests accept only JPEG, PNG, or WebP files up to 5 MiB and reject
malformed, unsafe, or unsupported files. Password changes require
current-password re-authentication, a matching confirmation, and a new
password of at least 12 characters with no composition rules. A successful
change invalidates all sessions, including the current session. Password
responses never include password values or secrets.

## Reports and Goals

- `GET /dashboard` and `GET /reports` render the owner-scoped report view.
  `period` is `YYYY-MM`, `YYYY`, or the inclusive range
  `YYYY-MM-DD..YYYY-MM-DD`; an omitted period selects the current month.
  `income_basis` is `earning_period` (default) or `received_date`, and
  `bill_basis` is `due_date` (default) or `payment_date`. The response labels
  each total with its canonical source basis and provides owner-scoped
  drill-down links.
- Transaction reports use posted income/expense transaction dates; transfers,
  card payments, and void transactions are excluded from cash-flow and actual
  spending totals. Budget plans and linked actuals use the full calendar
  months touched by the selected period; variance is planned minus actual.
  Income uses the selected income basis, bills use the selected bill basis,
  and snapshots use snapshot date. Due-date bill results are counts because
  the current Bill model does not persist an amount due; payment-date amounts
  use paid bills' saved `actual_amount`.
- `GET /reports/{id}/records?metric=...` returns the saved
  underlying records for the selected report and metric. The report ID is
  resolved together with the authenticated owner; a foreign owner's ID
  returns the normal not-found response. Supported metrics are income,
  actual spending, budget planned, budget actual, net cash flow, category
  spending, bills, and snapshots. Navigation links may repeat the non-financial
  period and basis selectors for a return link; the server always uses the
  owner-scoped saved report period, never those query values, for drill-down.
- Goals, contributions, rental, and consumption report sections depend on
  their source stories and are not represented as available until those
  canonical records exist.
- `POST /goals` creates a goal.
- `POST /goals/{id}/progress-entries` records a dated owner-scoped progress
  entry with an IDR amount and optional same-owner link to an existing
  transaction. The link does not create, change, or double-count a cash
  movement.
- `POST /goals/{id}/archive` archives without deleting history.

## Zakat and Contributions

- `POST /zakat/settings` saves configurable rates and assumptions.
- `POST /zakat/estimates` generates an estimate from selected sources.
- `POST /contributions` records an actual contribution.

An estimate response includes inputs, period, source breakdown, assumptions,
formula, result, prior payments, and non-authoritative labeling.

## Corrections and Deletion

- `PUT /records/{id}` applies a correction and explains financial effects.
- `DELETE /records/{id}` removes the owned record from active reports.

Both operations require ownership authorization and preserve any audit context
needed to explain the change.
