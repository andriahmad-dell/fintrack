# Implementation Plan: FinTrack Household Finance

**Branch**: `add-spec-kit` | **Date**: 2026-12-18
**Spec**: [spec.md](spec.md)

## Summary

Build a private, one-person household-finance web application for manual
post-cutover entry and reviewed future salary updates. Historical workbook data
is prepared externally as a private, rerunnable SQL seed targeting the canonical
MySQL schema; this is a database setup operation, not an app feature. Historical
and live activity use the same domain model. The application preserves planned
and actual values, reports explicit periods, reconciles account snapshots and
cutover balances, and generates configurable, non-authoritative zakat
estimates. It provides consumption analytics and separate management of one
house and one apartment rental, while preventing double counting across related
records. The interface is polished, branded with an app logo, responsive and
touch-friendly on phone and desktop, and preserves the existing CSS/JavaScript
stack where practical. Profile-photo and password changes, plus masked
bank-account/digital-wallet management, remain in scope.

The implementation direction is PHP with MySQL, local development through
Laragon, and deployment to the user's Hostinger plan. Exact runtime versions,
extensions, resource limits, and Hostinger capabilities have been separated
into verified local facts and unresolved target-hosting constraints rather than
assumed.

The Phase 9 report implementation covers currently persisted income, bill,
budget, transaction, and balance-snapshot records. It uses source-specific
date bases, exact IDR totals, owner-scoped drill-down, and migration
`010_report_periods.sql` on a separately provisioned local test schema; it
does not migrate the existing Phase 8 test schema. Goals, contributions,
rentals, and consumption remain dependent report sections until their source
stories are implemented. The current Bill schema has no expected due amount,
so due-date results report counts rather than fabricated IDR totals.

## Technical Context

**Language/Version**: PHP 8.3.36 is verified locally in Laragon; Hostinger's
PHP version and compatibility remain **NEEDS CLARIFICATION**.

**Primary Dependencies**: The application uses the PHP standard library.
PHPUnit 11.5 is selected as a development-only test runner and is compatible
with local PHP 8.3.36; Hostinger PHP compatibility remains **NEEDS
CLARIFICATION**, and PHPUnit is not a production dependency. Any PDF/text/OCR
dependency remains **NEEDS CLARIFICATION** pending explicit privacy decisions.
The implemented shared shell uses plain CSS and vanilla JavaScript without a
build pipeline; preserve that stack. No pre-existing PHP application source or
front-end stack existed at project start. The initial SQL migration is not an
application importer. Workbook parsing belongs only to the external private
seed-preparation process and is not an application dependency. Salary
reconciliation sums supplied non-take-home components as signed IDR values
and compares that total with the salary summary amount; it flags differences
without changing either value.

**Storage**: Local PHP `pdo_mysql`, the MySQL 8.4.3 client, and a read-only TCP
connection to the local MySQL 8.4.3 test schema are verified. MariaDB 12.3.4
and an empty production schema were reported from Hostinger preflight; schema
and migration compatibility still require a staging check. Hostinger's PHP
web runtime and extensions remain **NEEDS CLARIFICATION**.

**Testing**: Automated unit, integration, authorization, financial calculation,
synthetic SQL-seed idempotency/cutover/reconciliation/dashboard, payslip
extraction/review/privacy, consumption, rental cash-flow/double-counting,
responsive-layout, accessibility, and secure-file tests use PHPUnit 11.5
locally. Hostinger compatibility remains unverified and is a release gate.

**Target Platform**: Browser-based web application. Local development uses
Laragon PHP/MySQL; FinTrack remains in `C:\fintrack` and uses an isolated
loopback-only PHP development server rather than changing Laragon's shared
Apache configuration. Exact Hostinger plan capabilities and runtime versions
are **NEEDS CLARIFICATION**.

**Project Type**: Single web application with server-rendered pages and
server-side validation, responsive for phone and desktop browsers.

**Performance Goals**: Complete representative monthly review in 10 minutes;
seed cutover verification must reconcile every mapped account and report every
unresolved source row without truncation

**Constraints**: IDR precision, exact reconciliation, private-data isolation,
external private one-time SQL seed using the canonical schema plus manual
post-cutover entry and reviewed payslip intake, no application CSV/Excel
importer, no payslip transmission to a third party without an explicit
privacy/provider decision, no bank credentials or bank integrations, masked
account identifiers, optional payslip-original retention, no native iOS/Android
application, secure profile-photo handling, and single-count cash movements
without changing Laragon's shared Apache settings, JEDA, or JEDA's database.

**Scale/Scope**: One authenticated household user, monthly and annual records,
one house and one apartment rental, supported consumption categories, and
historical workbooks as one-time sources; bounded by the feature specification

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- [x] Privacy and security: authentication, server authorization, private-data
  isolation, secret configuration, and safe input/output are required.
- [x] Financial correctness: IDR, exact monetary arithmetic, explicit periods,
  traceability, and visible rejected/changed values are required.
- [x] Zakat: rates and assumptions remain configurable and estimates are
  non-authoritative.
- [x] Data integrity: the private SQL seed is rerunnable with stable duplicate
  keys, explicit account/owner mapping, source context, and visible
  reconciliation differences.
- [x] Runtime compatibility: PHP/MySQL/Laragon/Hostinger are retained, with
  exact versions and plan capabilities as validation gates.
- [x] Testing: financial, validation, authorization, synthetic seed/cutover,
  and security tests are required.
- [x] Release: GitHub-based deployment, secret separation, checks, observability,
  and rollback/recovery are required.
- [x] Scope: one-person household finances only; excluded integrations remain
  out of scope.
- [x] Responsive interface: phone and desktop layouts, touch-friendly controls,
  keyboard access, readable labels, and a FinTrack logo are required.
- [x] Profile security: photo change/remove and password change require
  server-side authorization, validation, and no secret exposure. Accept only
  JPEG/PNG/WebP through 5 MiB. Password changes require current-password
  re-authentication, matching confirmation, at least 12 characters with no
  composition rules, and invalidate all sessions.
- [x] Account safety: multiple bank/digital-wallet accounts use masked
  labels or suffixes only; never request/store full identifiers, passwords,
  PINs, or full payment credentials.
- [x] Historical data integrity: the external private seed targets canonical
  schema, is idempotent, reconciles cutover balances, and never creates app
  importer UI or unreviewed balancing entries.
- [x] Payslip privacy: extracted fields and line items require review and
  approval; original retention is optional and third-party processing requires
  an explicit privacy/provider decision.
- [x] Household and rental accounting: consumption quantities are unit-aware;
  rental deposits remain distinct from income and linked cash movements are
  never counted twice. Tenants have only an optional non-identifying alias,
  removable on request without deleting history; vacancy periods are explicitly
  dated and cannot overlap active leases. Goal progress uses dated
  owner-scoped entries, optionally linked to an existing transaction without
  creating a cash movement.

## Project Structure

### Documentation (this feature)

```text
specs/001-household-finance/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   └── http-contracts.md
└── spec.md
```

### Source Code (repository root)

```text
src/
├── config/
├── domain/
│   ├── finance/
│   │   ├── Bill.php
│   │   ├── BillSeries.php
│   │   └── BillService.php
│   ├── reports/
│   │   ├── ReportPeriod.php
│   │   └── ReportService.php
│   ├── consumption/
│   ├── payslips/
│   ├── rentals/
│   └── zakat/
├── http/
│   ├── controllers/
│   │   ├── BillController.php
│   │   └── ReportController.php
│   ├── middleware/
│   └── views/
│       ├── bills.php
│       ├── reports.php
│       ├── profile/
│       ├── accounts/
│       ├── consumption/
│       ├── payslips/
│       └── rentals/
├── persistence/
│   ├── BillRepository.php
│   ├── ReportRepository.php
│   └── migrations/
│       ├── 001_initial_schema.sql
│       ├── 003_bills.sql
│       └── 010_report_periods.sql
└── support/

public/
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
└── index.php

tests/
├── unit/
│   └── finance/
│       ├── BillTest.php
│       └── BillSeriesTest.php
├── integration/
│   └── BillWorkflowTest.php
├── contract/
│   └── BillContractTest.php
├── security/
└── fixtures/
    └── seeds/  # synthetic fixtures only
```

**Structure Decision**: Use one server-side PHP web application with domain
services separated from HTTP and persistence. Local web development uses PHP's
built-in server bound to loopback on a non-80 port so Apache's shared
configuration and JEDA remain unchanged. This preserves a simple first
release and keeps financial rules testable without selecting a framework.
Inspect and reuse existing CSS/JavaScript assets and conventions where
practical; the implemented shell uses the existing plain CSS and vanilla
JavaScript assets without a build pipeline. Separate domain areas
will own payslip review, consumption, and rental records while linking each
monetary movement to one canonical income/expense/transaction record for
reporting. The external seed writes directly to the canonical schema and
retains stable source keys and payload hashes on seedable records; no app
upload/parser/mapping/approval interface or importer permission is created.
One shared account-balance calculation accepts a confirmed balance anchor and
date range. Historical snapshot intervals are reconciled from the prior
confirmed snapshot through the target snapshot's end-of-day using posted,
mapped transactions. If no prior confirmed balance exists, that interval is
reported as underdetermined, not balanced with a fabricated amount. The final
confirmed end-of-day cutover snapshot sets `Account.opening_balance` and
`Account.opening_date`; only posted transactions dated strictly after that date
change the live post-cutover balance. Synthetic-only local checks prove
idempotency and reconciliation; the real seed and reconciliation report remain
outside Git, fixtures, CI logs, and web-accessible paths.

Bill recurrence uses an owner-scoped `BillSeries` and separate dated `Bill`
occurrences. Monthly, quarterly, and yearly occurrences are created only by an
explicit per-occurrence approval; no background scheduler is assumed. An
expected due date and a unique series/due-date constraint make retries safe.
Advancement clamps missing month days while retaining the series' original
anchor day. Editing `next_due_date` overrides only the next occurrence and
does not reset that anchor. Migration `003_bills.sql` depends directly on the
verified `001_initial_schema.sql`; no lower-numbered migration is assumed.

## Complexity Tracking

No constitution violations require exceptions. Exact environment verification
remains a mandatory planning gate, not a waived requirement.

Open implementation choices remain explicit and block dependent implementation
decisions:

- Existing CSS/JavaScript stack: none found in the repository snapshot; inspect
  before selecting a lightweight approach and preserve it where practical.
- Formal accessibility standard remains unresolved; representative responsive
  regression viewports are 375x812 and 1366x768 CSS pixels.
- Logo source, brand colors, and export formats: unresolved.
- Historical workbook filenames, sheets, date conventions, formulas, and
  record mappings: these are inputs to the external private preparation step,
  not app implementation dependencies. The checked-out source data is not
  present and must not be added to the repository.
- Explicit cutoff date, per-account confirmed reference balances, prior
  confirmed snapshots for historical reconciliation, and source coverage remain
  inputs to private preparation; missing anchors and unexplained differences
  remain unresolved and do not authorize fabricated opening adjustments.
- Local PHP 8.3.36, `pdo_mysql`, and a read-only TCP connection to the local
  MySQL 8.4.3 test schema are verified. Synthetic migration/seed/cutover checks
  remain required; Hostinger runtime compatibility is unresolved.
- Payslip extraction/OCR engine, supported formats/size, confidence thresholds,
  provider, privacy decision, and original retention policy: unresolved; no
  third-party transmission is permitted until an explicit decision is recorded.
- Standard consumption units and conversion rules: unresolved; incompatible
  units must not be compared or silently converted.
- Whether rental inventory may grow beyond one house and one apartment:
  unresolved; initial implementation scope remains the specified two properties.
