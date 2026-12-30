# Implementation Plan: FinTrack Household Finance

**Branch**: `staging/hostinger` | **Date**: 2026-12-29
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

## Hostinger Staging Release Design

This section plans a staging-only release and does not authorize deployment.
Repository-root automatic deployment remains off. Releases are prepared and
reviewed locally, then any Hostinger action requires its own explicit approval.
The previously reported repository-root deployment placed the full checkout in
the web root; the replacement package must expose only the approved public
entry point and assets.

The public document root is `public_html/fintrack/`, containing only
`index.php`, `assets/css/app.css`, and `assets/js/app.js`. The private release
root is the sibling tree
`fintrack-staging-private/releases/e546b93f/`, containing `src/`, `vendor/`,
and Composer metadata needed to reproduce its production autoloader. The
installed entry point uses `__DIR__` for its public root and resolves the
private release with `dirname(__DIR__, 2)`. Profile-photo and payslip storage
must be configured outside the entire `public_html` tree; both storage
components receive the actual public document root and retain their existing
path validation. Upload and cleanup capabilities remain disabled pending
separate hosting verification.

The staging entry-point change was rehearsed on Windows in a disposable
split-root mirror with a no-connection database stub. This verifies local path
resolution and Composer loading only; it is not a Hostinger PHP or filesystem
permission test. The candidate release is based on revision `e546b93f` with
recorded local Composer classmap and split-root entry-point changes, not a
pristine build of that commit. Linux package validation must copy the
candidate into an already-running local Linux container filesystem, not use a
Windows bind mount. At planning time the local Docker endpoint was Linux but
had no cached PHP CLI image. For T163, a dedicated local PHP 8.3 test image
with the required extensions was built from the already-cached pinned official
PHP base using its configured Debian repositories. This local package
validation does not establish Hostinger runtime compatibility. The MariaDB
package rehearsal is a separate local result and does not authorize or
establish hosted import compatibility.

Review any `/login` front-controller rewrite alongside, and without replacing,
the Hostinger-managed Basic Auth rules. Static assets should remain directly
servable. The previously reported staging password gate must continue to
block unauthenticated requests. A static HTTPS test-page response can establish
only TLS/static-file delivery for that path; it does not establish PHP
compatibility, private-directory readability, routing, application
authentication, or database connectivity.

Before staging file cutover, verify a staging-only pre-cutover backup of the
FinTrack public tree and private release/configuration/storage, record its
inventory and checksum, and confirm the recovery copy is readable. No such
backup verification is evidenced by the current local repository or rehearsal,
so it remains a gate. On failure, stop and restore only the FinTrack staging
paths from that verified copy; do not alter the parent `public_html/.htaccess`,
`.htpasswd`, the main site, `jeda`, or unrelated hosting files. Database
rollback/import is a separate approval gate and is not implied by file
rollback.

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
CLARIFICATION**, and PHPUnit is not a production dependency. Payslip intake is
specified as local-only: `smalot/pdfparser` `^2.15`, Poppler `pdftoppm`
26.09.0, and Tesseract 5.4.0.20240606 with `eng`/`ind` are verified locally
against synthetic inputs. Upload limits, Hostinger runtime/resource
compatibility, and production storage/scheduling remain unverified; no remote
provider or network fallback is permitted.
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
Apache configuration. Staging uses a reviewed, manual split-root package;
repository-root automatic deployment remains off. Exact Hostinger PHP/web
runtime, filesystem access, rewrite, and plan capabilities are **NEEDS
CLARIFICATION**.

**Project Type**: Single web application with server-rendered pages and
server-side validation, responsive for phone and desktop browsers.

**Performance Goals**: Complete representative monthly review in 10 minutes;
seed cutover verification must reconcile every mapped account and report every
unresolved source row without truncation

**Constraints**: IDR precision, exact reconciliation, private-data isolation,
external private one-time SQL seed using the canonical schema plus manual
post-cutover entry and reviewed payslip intake, no application CSV/Excel
importer, no payslip or extracted-text transmission to third parties, no
network extraction fallback, no bank credentials or bank integrations, masked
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
- [x] Payslip privacy: extraction is local-only; extracted fields and line
  items require owner review and approval; originals are deleted by default,
  with explicit 30-day retention opt-in.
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
│   │   ├── ReportController.php
│   │   └── PayslipController.php
│   ├── middleware/
│   └── views/
│       ├── bills.php
│       ├── reports.php
│       ├── profile/
│       ├── accounts/
│       ├── consumption/
│       ├── payslip-review.php
│       └── rentals/
├── persistence/
│   ├── BillRepository.php
│   ├── ReportRepository.php
│   ├── PayslipReviewRepository.php
│   └── migrations/
│       ├── 001_initial_schema.sql
│       ├── 003_bills.sql
│       ├── 004_payslip_review.sql
│       └── 010_report_periods.sql
└── support/

bin/
└── purge-expired-payslips.php

public/
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
└── index.php

tests/
├── unit/
│   ├── finance/
│   │   ├── BillTest.php
│   │   └── BillSeriesTest.php
│   └── payslips/
│       ├── PayslipExtractionTest.php
│       └── PayslipUnavailableExtractionTest.php
├── integration/
│   ├── BillWorkflowTest.php
│   ├── PayslipReviewWorkflowTest.php
│   ├── PayslipApprovalIdempotencyTest.php
│   ├── PayslipExpiryWorkflowTest.php
│   └── PayslipReviewResponsiveTest.php
├── contract/
│   ├── BillContractTest.php
│   └── PayslipReviewContractTest.php
├── security/
│   └── PayslipPrivacyTest.php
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
retains stable source keys and payload hashes on seedable records; no workbook
upload/parser/mapping/approval interface or importer permission is created.
Payslip source files, extracted text, and rasterized intermediates remain
private outside the web root. Payslip approval locks the owner-scoped review
and atomically persists salary, components, and its unique salary link while
scrubbing draft payload columns. Every review read, edit, and approval enforces
the pending review's `draft_expires_at` in application logic; an already
approved retry returns its existing salary link. The cleanup command scrubs
expired database payloads and retries file deletion but does not determine
validity.
Production uploads remain disabled until Hostinger's local extraction and
scheduled-cleanup capabilities are verified.
For Hostinger staging, use the reviewed split-root package and do not enable
repository-root auto-deploy. The existing manual production workflow is not a
staging cutover mechanism.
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

For Phase 11, represent rent installments and deposit receipts/refunds as
separately dated, owner-scoped movements with independent canonical links.
Paid rent and operating costs without an existing link create corresponding
canonical income/expense records, so general and rental reporting count each
movement once. Preserve the existing rental summary fields and deposit
liability classification. Populate charge and deposit summary links only when
exactly one corresponding movement exists; otherwise leave them null and use
the individual movement links. Reject overpayments; record advance rent against a
separate charge. New canonical movements require an explicit account or
unallocated choice, with a balance warning for the latter. Deposit receipts
and refunds affect account balances and general net cash flow as liabilities,
but not income, expenses, or rental net cash flow.
Shared costs use explicit per-property allocations, with any remainder outside
the rentals and one underlying expense movement.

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
- The staging branch's split-root entry point has passed a Windows
  no-connection rehearsal. A local MariaDB 12.3.4 fresh-package rehearsal passed
  with the observed Hostinger schema defaults and SQL mode; neither result
  verifies Hostinger web PHP, filesystem access, Basic Auth/rewrite behavior,
  database import-session settings, or hosted data state.
- Payslip policy and local parser/OCR verification are recorded in
  `research.md`; Hostinger parser/OCR, private-storage, and scheduled-cleanup
  compatibility remain unverified. Production upload must remain disabled
  until those Hostinger capabilities are verified.
- `004_payslip_review.sql` and `fintrack_t011_payslip_test` are proposed
  verification targets only and require separate approval before provisioning
  or use. Do not touch t009, t010, or the application database.
- Standard consumption units and conversion rules: unresolved; incompatible
  units must not be compared or silently converted.
- Whether rental inventory may grow beyond one house and one apartment:
  unresolved; initial implementation scope remains the specified two properties.
