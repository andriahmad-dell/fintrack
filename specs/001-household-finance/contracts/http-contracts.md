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

- `POST /budgets` creates a monthly budget and planned line items.
- `PUT /budgets/{id}` edits planned values without changing actual values.
- `POST /bills` creates a recurring or one-time bill.
- `POST /bills/{id}/settlements` records a payment in the payment month.
- `POST /bills/{id}/status` changes status without deleting history.

## Income and Accounts

- `POST /income` creates salary or other income.
- `POST /income/{id}/components` adds salary components.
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

- `POST /payslips` begins a salary intake from a PDF or image.
- `GET /payslips/{id}/review` returns extracted fields and line items with
  source text, confidence/unknown status, and correction fields.
- `PUT /payslips/{id}/review` saves user corrections and review decisions.
- `POST /payslips/{id}/approval` saves salary and components only after
  explicit user approval.
- `DELETE /payslips/{id}/source` removes the original document when the user
  declines or revokes optional retention.

Payslip-derived salary is never persisted before review and approval. The
original document is optional and its retention choice is explicit. No
third-party provider receives payslip content without an explicit privacy and
provider decision; absent that decision, no transmission occurs. Extraction
failure or cancellation creates no salary records.

## Consumption and Rental Management

- `POST /consumption` creates a categorized consumption record with optional
  quantity/unit and a link to its underlying expense, bill, or transaction.
- `GET /consumption/reports` returns supported category totals, period
  comparisons, and unit-compatible usage comparisons.
- `POST /rentals/properties` creates a house or apartment record.
- `POST /rentals/{property_id}/leases` creates or updates a tenant lease.
- `POST /rentals/{property_id}/vacancies` records an inclusive vacancy
  interval; an omitted end date means the vacancy is ongoing. Invalid date
  order or overlap with an active lease is rejected.
- `DELETE /rentals/tenants/{tenant_id}/alias` clears the optional
  non-identifying alias on the owner's request, at any time, while preserving
  non-identifying lease and financial history.
- `POST /rentals/{property_id}/charges` records rent due and paid amounts,
  dates, and any linked income/transaction.
- `POST /rentals/{property_id}/deposits` records a refundable deposit and its
  receipt/refund links.
- `POST /rentals/{property_id}/costs` records property operating costs and
  links any underlying bill or expense/transaction.
- `GET /rentals/reports` returns per-property and combined occupancy, rent due,
  rent received, outstanding rent, deposits, costs, and net cash flow.

All consumption and rental operations require authentication and owner-scoped
authorization. A link to an underlying cash movement prevents the same amount
from being counted again in dashboard, consumption, rental, or general reports.
Deposits are not income, and due amounts are not treated as received cash.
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

- `GET /reports?period=...&basis=...` returns totals and drill-down links.
- `GET /reports/{id}/records` returns underlying saved records.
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
