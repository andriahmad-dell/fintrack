# Phase 0 Research

## Environment Verification Status

The verified local PHP CLI is 8.3.36 at
`C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe`; it loads
`C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.ini`, with `PDO` and
`pdo_mysql` enabled. The verified MySQL client is 8.4.3 at
`C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`. The local MySQL server
version and connectivity were confirmed by the user-provided output of a
read-only CLI query: `DATABASE()` returned `fintrackdev` and `VERSION()` returned
`8.4.3`. This verifies the local connection only; it does not validate schema
migrations, synthetic seed idempotency, cutover reconciliation, or production
compatibility. Composer is not available on PATH; the bundled Composer 2.10.3
PHAR at `C:\laragon\bin\composer\composer.phar` is available for local project
setup.

Per user-provided setup details, Laragon Apache remains on port 80 serving
`C:\laragon\www`, where JEDA already runs. FinTrack remains in `C:\fintrack`;
do not change Apache's shared settings, JEDA, or its database. For isolated
local web development, use PHP's built-in server bound only to loopback on a
non-80 port. Do not copy or expose FinTrack under the shared web root. No
production database was accessed.

## Local MySQL Foundation Verification

During the initial T009 verification, the dedicated test connection was
verified over loopback to the Laragon
MySQL 8.4.3 server as `fintrack_test@localhost`, selecting the disposable
`fintrack_t009_test` schema. Its grants were schema-scoped and had no
`WITH GRANT OPTION`; the schema was empty before migration. The pre-existing
grant and partial contents of `fintrack_test` were left intact.

Repository history places `001_initial_schema.sql` on `add-spec-kit`, not
`origin/main`; repository search found no application migration runner. The
only observed application was the local test attempt below. A prior
owner-reported Hostinger preflight found an empty production schema; no shared
environment was accessed for this verification.

An initial application attempt stopped with SQLSTATE `42000` while creating
`monthly_budgets`: `year_month` is reserved in MySQL 8.4.3
(`INFORMATION_SCHEMA.KEYWORDS` reports `YEAR_MONTH` as reserved). The
migration was corrected to quote that identifier in its column and index
definitions without changing the column name. DDL before the failure remains
installed in `fintrack_test`: `users` and `accounts`, both verified as InnoDB
with their declared indexes and owner foreign key. No tables were dropped or
reset there. The corrected migration then ran from scratch in
`fintrack_t009_test`: all 9 tables are InnoDB, all 36 declared indexes match
their names, column order, and uniqueness, and all 16 foreign keys match their
columns, targets, and rules. The one additional index is the InnoDB
foreign-key-support index. The partial `fintrack_test` was not changed.

The opt-in real-MySQL transaction check passed against the fully migrated
`fintrack_t009_test` schema: a committed synthetic row was visible on a fresh
connection, an intentional exception propagated and its row was absent on a
fresh connection, and only the generated fixture rows were cleaned up.
PHPUnit passed with 31 tests and 74 assertions. Hostinger web-runtime and
staging MariaDB checks remain separate gates.

## Phase 4 Local MySQL Preflight

On 2026-12-25, the Phase 4 preflight connected through loopback to the local
Laragon MySQL 8.4.3 process, selecting `fintrack_t009_test` as
`fintrack_test@localhost`. The expected nine InnoDB base tables, 16 foreign
keys, 37 indexes (including the InnoDB foreign-key-support index), and the
unique owner/month budget index were present. The first `SHOW GRANTS` check
also reported privileges on the partially migrated `fintrack_test` schema, so
the check stopped before any writes. The owner later reported correcting the
grant; that initial blocker was superseded by the verification below.

## Phase 4 MySQL Budget Workflow Verification

After the grant correction, a fresh read-only preflight verified the local
Laragon `mysqld.exe` process, loopback configuration, MySQL 8.4.3,
`fintrack_test@localhost`, selected schema `fintrack_t009_test`, and no active
roles. `SHOW GRANTS` showed only global `USAGE` and `ALL PRIVILEGES` on
`fintrack_t009_test`; the partial `fintrack_test` schema was not accessed.
Before test writes, the target contained exactly nine expected InnoDB tables,
16 foreign keys, 37 indexes, and the unique `(owner_id, year_month)` budget
index; every table was empty. No migration or DDL was run.

The focused synthetic budget workflow passed on MySQL 8.4.3: **1 test, 24
assertions**. It verified two-owner isolation, month-specific actuals, planned
amount updates without changing actuals, duplicate owner/month rejection,
prior-month retention, seed provenance preservation, and denied cross-owner
writes. An initial attempt exposed a test-fixture link to the wrong month's
line item; the fixture was corrected and the focused test then passed. A fresh
connection confirmed that cleanup left all nine tables empty. T031 and T036
are verified. Hostinger web-runtime and staging MariaDB compatibility remain
separate gates.

## Phase 5 Local MySQL Bill Workflow Verification

Before DDL and test writes, a read-only preflight verified loopback access to
Laragon MySQL 8.4.3 as `fintrack_test@localhost`, selected
`fintrack_t009_test`, no active roles, and only global `USAGE` plus privileges
scoped to that schema with no grant option. The schema matched the nine-table
corrected 001 baseline; every table was empty. `003_bills.sql` was inspected
and contained no schema switch, cross-schema reference, or destructive DDL.
It depends directly on 001 and creates only `bill_series` and `bills`.

The two migration statements applied successfully. Verification found 11
InnoDB tables, 21 foreign keys, 47 indexes, and all three bill check
constraints. The opt-in US2 workflow and the budget regression passed together
on the migrated schema: **2 tests, 73 assertions**. These synthetic tests
covered recurrence approval/retries and anchor-day clamping, prior-occurrence
preservation, two-owner denial and own-record access, masked same-owner
accounts, cross-month settlement, one posted cash movement, duplicate
settlement denial, and rollback after an injected post-insert failure. A fresh
postflight connection confirmed all 11 tables were empty after cleanup; the
migration remains installed.

The focused bill unit/contract tests passed (**17 tests, 89 assertions**). The
full PHPUnit suite, with both opt-in MySQL workflows enabled, passed (**73
tests, 339 assertions; no skips**). Composer validation reported only the
existing missing-license warning; configured PHP lint, formatting, and
`git diff --check` passed.

The bill entry, review, recurring-schedule, and settlement screens were
exercised using synthetic records in VS Code integrated Chromium 150.0.7871.250
at 375x812 and 1366x768 CSS pixels. Both viewports had no horizontal page
scrolling; visible controls met the 44px touch-target minimum; fields had
accessible labels and valid error-description references. Keyboard focus moved
through the skip link, brand, mobile menu, and navigation, with visible focus.
Synthetic one-time entry and settlement submissions completed through the UI
fixture. No real seed or financial data was used. Hostinger web-runtime and
staging MariaDB compatibility remain separate gates.

## US1 Budget Screen Verification

The budget entry and review templates were exercised through the loopback-only
synthetic UI fixture in VS Code integrated Chromium 150.0.7871.250. At
375x812 CSS pixels, both screens had no horizontal page scrolling and used a
single-column layout; visible form fields and buttons met the 44px touch-target
minimum and each visible form field had an associated label. At 1366x768, the
review screen used two columns, had no horizontal page scrolling, and all six
visible navigation links measured 44px high.

Keyboard traversal showed visible focus and a logical order through the skip
link, wordmark, navigation, month selection, and budget fields. The mobile menu
opened and closed with Escape and restored focus to its toggle. A synthetic
422 field error was announced with text, associated to the planned amount,
marked invalid, and focused. The review view showed synthetic planned,
transaction-derived actual, and planned-minus-actual variance values. The
fixture and its synthetic error response persist nothing; the separate
MySQL-backed workflow verification is recorded above.

The project owner reported a Hostinger preflight observation of MariaDB 12.3.4
and no tables in the production database. This implementation pass did not
access that database. The observed engine version does not establish schema or
migration compatibility: verify MariaDB compatibility on staging as a separate
gate. Hostinger's PHP web runtime, extensions, resource limits, and plan
capabilities remain unverified. The local PHP 8.3 CLI with `pdo_mysql` does not
establish web-runtime compatibility. Hostinger-specific dependencies and
deployment choices stay blocked rather than assumed.

## Decision: PHP/MySQL web application without an assumed framework

**Rationale**: The constitution requires PHP and MySQL. Local PHP 8.3.36,
`pdo_mysql`, and a MySQL 8.4.3 test-schema connection are verified, but the
Hostinger runtime remains unverified. A minimal PHP implementation avoids
choosing a framework or dependency that may exceed the target hosting
constraints.

**Alternatives considered**:
- Framework-first implementation: rejected because framework compatibility
  cannot be verified from the repository.
- JavaScript-based application: rejected because the constitution requires PHP.
- Direct database access from presentation code: rejected because financial
  rules and authorization must be independently testable.

## Decision: Keep local web serving isolated from JEDA

**Rationale**: Laragon Apache already serves JEDA from `C:\laragon\www` on port
80. FinTrack stays at `C:\fintrack`; local development uses the PHP built-in
server on loopback and an available non-80 port, without changing shared
Apache settings, copying source into the shared web root, or touching JEDA's
database.

**Alternatives considered**:
- Change the shared Apache document root or virtual-host configuration:
  rejected because it could affect JEDA and violates the user's constraint.
- Copy or link FinTrack into `C:\laragon\www`: rejected because it duplicates
  or exposes the project under a shared web root.

## Decision: Separate domain, HTTP, and persistence responsibilities

**Rationale**: Financial calculations, authorization, seed reconciliation, and
reporting are security-sensitive and must be testable independently.

**Alternatives considered**:
- Single-file scripts: rejected because they would obscure financial rules and
  increase regression risk.
- Microservices: rejected as unnecessary for one household user.

## Decision: Use exact decimal arithmetic and explicit rounding rules

**Rationale**: The constitution prohibits floating-point monetary arithmetic.
The plan will use a decimal-compatible representation and define rounding at
the smallest supported IDR unit. Any rounding behavior must be tested.

**Alternatives considered**:
- Floating-point storage/calculation: rejected by the constitution.
- Currency conversion: rejected; only IDR is in scope.

## Decision: Compare salary take-home with signed component totals

**Decision**: At the user's confirmation on 2026-12-25, calculate the total
from every supplied non-take-home salary component using its signed IDR amount
and compare it with the salary summary amount. Flag a difference for review;
never change either value. If no non-take-home component is supplied, the
sum-based comparison is unavailable.

**Rationale**: Component signs remain as entered, avoiding an inferred
earnings/deduction classification. The user-approved rule provides a
deterministic comparison while preserving variable component values.

## Decision: Preserve period bases instead of deriving one date

**Rationale**: Due date, payment date, earning period, received date, and
snapshot date can differ. Reports must store and expose the period basis.

**Alternatives considered**:
- One generic date: rejected because it would lose cross-month meaning.
- Automatically choosing a date: rejected because it could silently change
  financial reporting.

## Decision: Prepare historical data outside the application

**Rationale**: Historical workbooks are transformed by a private, one-time
preparation step into rerunnable SQL targeting the canonical MySQL schema. The
application has no workbook upload, parsing, mapping, preview, approval, or
administrator import feature. Historical and live financial records use the
same domain entities, and dashboards read persisted records.

The private preparation must use stable per-record source keys and payload
hashes, map every row to the intended `owner_id` and explicit canonical account,
and report conflicts rather than overwrite mismatched records. Real workbooks,
seed SQL, and reconciliation reports remain outside Git, fixtures, CI logs, and
web-accessible paths. Only synthetic fixtures may be used for local and CI
verification.

**Alternatives considered**:
- An in-app or administrator workbook importer: rejected by the requested
  application boundary.
- A one-off non-rerunnable SQL script: rejected because safe retry and
  repeatability are required.
- Guessing source mappings, duplicate resolution, or account assignments:
  rejected; ambiguous data remains flagged for private review.

## Decision: Anchor each account at a confirmed cutover balance

**Rationale**: Each account uses an explicit cutoff date and confirmed
end-of-day balance as its opening balance. The same application balance
calculation reconciles historical snapshot intervals from the prior confirmed
snapshot through the current snapshot's end-of-day using posted, mapped
transactions. If no prior confirmed balance exists, history is underdetermined
and remains unresolved. The live calculation applies only posted transactions
dated strictly after the cutover date; earlier transactions remain available
for historical reports but do not alter the anchored post-cutover balance.

Reconciliation output records cutoff, reference balance, computed balance,
difference, and unresolved source rows by account. A matching balance is not
proof that history is complete. Plans, forecasts, subtotals, and snapshots are
not cash movements; no balancing entries are invented.

**Alternatives considered**:
- Count all historical transactions against a cutoff balance: rejected because
  it double counts activity already reflected in that balance.
- Alter opening balances to force reconciliation: rejected because it hides
  unexplained differences and invents balancing entries.
- Treat the cutover anchor itself as proof that earlier history reconciles:
  rejected because that comparison is tautological; a prior confirmed snapshot
  is required for an independent historical interval check.

## Decision: Use configurable, non-authoritative zakat assumptions

**Rationale**: The clarified policy uses 2.5% for monthly take-home salary,
5% for rental income, and a user-entered custom percentage for other income.
The implementation must retain all assumptions and show the formula and inputs.

**Alternatives considered**:
- Hard-coded rates: rejected because the user can change rates.
- Religious ruling or official advice: rejected by the constitution and spec.

## Decision: Preserve any existing CSS/JavaScript stack where practical

**Rationale**: The repository snapshot contains no CSS, JavaScript, package
manifest, or frontend configuration. The responsive interface must therefore
inspect and preserve existing conventions if they appear later, but no framework
or asset pipeline is selected from assumptions. The interface remains branded,
responsive, touch-friendly, and accessible on phone and desktop.

**Alternatives considered**:
- Assume a frontend framework: rejected because no existing stack exists.
- Add a framework without verified compatibility: rejected by the constitution.
- Use native iOS/Android: rejected by the clarified responsive-web requirement.

## Decision: Local-only payslip extraction, review, and retention

**Selected policy**:

- Accept PDF, JPEG/JPG, and PNG files up to 10 MB each; accept at most five
  pages per PDF. HEIC is deferred.
- Read embedded PDF text locally first. For image-only/scanned PDFs, rasterize
  locally and use Tesseract OCR with the `eng` and `ind` language data. Images
  use the same local OCR path.
- Selected local components are `smalot/pdfparser` for embedded PDF text and
  Poppler's `pdftoppm` for PDF rasterization. Tesseract is the selected OCR
  engine. Their local PHP runtime compatibility is recorded below; this does
  not establish Hostinger compatibility.
- Keep extracted values as untrusted draft data. Preserve source evidence during
  review. Flag missing, unknown, ambiguous, and unscored fields; flag a
  meaningful native field score below 90%. Do not synthesize or infer scores.
  Explicit owner approval of reviewed values is required before saving salary
  or component records.
- Do not transmit payslips or extracted text to third parties, and do not use a
  network fallback. If a local dependency is unavailable or extraction fails,
  save no salary records and leave manual salary entry available.
- Store originals, extracted text, and rasterized intermediates privately
  outside the web root. Expire unapproved drafts and their source material 24
  hours after upload. On approval, purge extracted text and intermediates and
  delete the original by default. Only an explicit owner opt-in retains the
  original, for 30 days from approval. The owner may delete a retained original
  earlier. File-removal failures remain explicitly pending and are retried by
  cleanup.
- At expiry, scrub `file_name`, `file_hash`, `extracted_fields`, `line_items`,
  `reviewed_fields`, `confidence_by_field`, `unknown_fields`, `corrections`,
  and `source_text_reference` from the database row. On approval, scrub the
  same fields in the same database transaction that persists salary,
  components, and the approval link, retaining the approved records and
  `salary_record_id` for approval retries. Keep only the opaque original-file
  reference while it is required for opt-in retention or deletion retry; clear
  it after successful deletion.
- Expiry is enforced by application logic, not by scheduler status. Every
  owner-scoped read, edit, and approval of a pending review checks
  `now >= draft_expires_at`; an expired pending draft is hidden, non-editable,
  and non-approvable even if the cleanup job is late. A retry for an already
  approved review returns its existing linked salary regardless of the
  original draft deadline. Cleanup sweeps and scrubs expired rows and retries
  physical file deletion.
- A successful approval is idempotent: a retry returns the existing salary
  record. Lock the review and atomically save salary, components, and the
  unique review-to-salary link so concurrent approvals cannot duplicate them.

**Local runtime verification (2026-12-25; Hostinger compatibility remains
unverified)**:

- On local PHP 8.3.36, Composer 2.10.3 installed `smalot/pdfparser` v2.15.0
  with the bounded `^2.15` requirement. This CLI had `php_zip.dll` available
  but not enabled; Composer installation succeeded using the process-only
  `-d extension=zip` option without changing `php.ini`.
- Poppler `pdftoppm` v26.09.0-0 and Tesseract v5.4.0.20240606 were installed
  locally. Tesseract's installer supplied `eng`; `ind.traineddata` came from
  the official `tesseract-ocr/tessdata_fast` repository and has SHA-256
  `69786901DA87AB8766C1EA7FBB10B28F2110C14DA3F6C8F2735DF131FBA95D88`.
- The local PHP extraction process was given explicit
  `FINTRACK_TESSERACT_PATH` and `FINTRACK_PDFTOPPM_PATH` values plus a
  process-only `TESSDATA_PREFIX`. That prefix points directly to the combined
  `tessdata` directory, which includes the `eng`/`ind` models and Tesseract's
  `configs`/`tessconfigs` files needed for TSV output. No application `.env`
  or persistent `php.ini` setting was changed.
- Real local extraction passed with synthetic data for embedded-text PDF,
  rasterized scanned PDF, JPEG, and PNG inputs. Values, periods, line items,
  source evidence, and native OCR word confidence were checked; fields without
  meaningful field scores remained explicitly unscored. The focused
  no-database extraction/fail-closed PHPUnit checks passed **8 tests and 64
  assertions**. These local checks do not verify production upload limits or
  Hostinger resource constraints.
- For a fresh local Composer install, enable PHP ZIP for that command or make
  `unzip`/`7z` available; this environment had neither ZIP enabled by default
  nor an archive utility recognized by Composer.
- Hostinger parser/OCR compatibility, PHP process execution, upload limits,
  private-storage ACLs for the deployed web/cleanup identities, memory and
  execution-time limits, and scheduled cleanup still require separate
  verification.
- On Windows, verify the private storage directory ACL for both the web and
  cleanup-task identities before setting
  `FINTRACK_PAYSLIP_STORAGE_ACL_VERIFIED=1`; upload and cleanup remain disabled
  without that explicit verification. The application does not change existing
  directory ACLs automatically.
- Verify the actual Hostinger web PHP runtime, required extensions/binaries,
  storage permissions, and scheduled-cleanup capability before enabling
  production uploads. Production upload remains disabled until both extraction
  and cleanup scheduling are verified.

**Alternatives considered**:
- Treat OCR output as authoritative: rejected because extraction can be wrong.
- Use a remote parser/OCR provider or network fallback: rejected by the
  approved local-only privacy boundary.
- Retain originals by default or indefinitely: rejected; deletion is the
  default and opt-in retention is limited to 30 days after approval.

## Decision: Keep consumption/rental analysis linked to canonical cash movements

**Rationale**: Consumption usage and rental operational records provide
analytics, but a linked bill, expense, income, deposit, or transaction remains
the single representation of the cash movement. Unit comparisons require
compatible units; refundable deposits are not rental income.

**Alternatives considered**:
- Add consumption and rent amounts as separate reportable payments: rejected
  because it double counts the same movement.
- Automatically convert incompatible usage units: rejected until explicit
  conversion rules are approved.

## Accepted V1 Decisions (2026-12-18)

- Tenant records contain only an optional non-identifying alias; contact
  details and free-text tenant notes are excluded. The user may clear or
  anonymize the alias at any time while non-identifying lease and financial
  history remains; no automatic retention period is set.
- Vacancy periods use inclusive start and supplied end dates; an omitted end
  date means the period is ongoing. Reject an end date before the start and
  overlap with an active lease.
- Profile photos accept JPEG, PNG, or WebP up to 5 MiB.
- Password changes require current-password re-authentication, matching
  confirmation, at least 12 characters with no composition rules, and
  invalidate all sessions including the current session.
- Bank and digital-wallet records accept only a non-identifying label or
  masked suffix. Never request or store the full identifier, banking password,
  PIN, or full payment credential.
- Goal progress is a dated, owner-scoped entry with an IDR amount and optional
  same-owner reference to an existing transaction; the reference creates no
  additional cash movement.

## US10 Interface Approach

Inspection found no CSS or JavaScript source/assets, front-end package
manifest, existing server-rendered views, or approved logo asset in this
checkout. The proposed default for US10 is a server-rendered PHP layout with
plain CSS and vanilla JavaScript served directly from `public/assets`; this
adds no framework or build pipeline.

Until the owner approves a logo, the interface uses the text wordmark only;
T026 and logo-dependent brand checks remain open. Brand colors and a formal
accessibility standard also remain unapproved. Any palette used for this shell
is provisional, not the official FinTrack brand, and accessibility claims are
limited to tested behaviors rather than a named conformance standard. The
responsive test viewports remain 375x812 and 1366x768 CSS pixels.

Rendered browser verification used the VS Code integrated Chromium 150 browser
against the loopback-only synthetic entry/review fixture. At 375x812 CSS
pixels, the page had no horizontal overflow, the content used one column, the
menu opened and closed with Escape, all five revealed navigation links were
44px high, and form controls were at least 44px high. At 1366x768, the page had
no horizontal overflow, the content used two columns, and all visible
interactive targets were at least 44px high. Keyboard traversal exposed a
visible focus outline and followed skip link, wordmark, navigation, then form
controls; the mobile menu returned focus to its toggle on Escape. The
field-associated error appeared as an alert with a textual `Error:` prefix.
The synthetic preview action reported that it saved nothing.

These browser and PHPUnit results cover only the shared shell and synthetic
entry/review view. They do not validate the dashboard, payslip, consumption, or
rental workflows, do not establish the 95% app-wide criteria, and do not claim
conformance to an unselected accessibility standard.

## Open Decisions Before Implementation

- Formal accessibility standard. Responsive test sizes are 375x812 and
  1366x768 CSS pixels.
- Logo source, brand colors, and required export formats.
- Private source workbook layouts, mapping decisions, and confirmed cutoff
  balances must be resolved outside the repository before the real seed is
  prepared. These are not blockers to synthetic schema/cutover testing.
- Supported unit catalog and any approved conversions for consumption analytics.
- Whether rental inventory may grow beyond one house and one apartment.

These choices are intentionally unresolved and must be decided or documented
as constraints before implementation; they must not be guessed.

## Validation Gates Before Implementation

The following facts are intentionally unresolved until the project owner
verifies them:

- Exact PHP version on Hostinger; local PHP CLI version is verified as 8.3.36.
- MariaDB schema/migration compatibility on staging; MariaDB 12.3.4 and an
  empty production schema were reported from preflight, but production was not
  accessed during implementation.
- Hostinger web PHP runtime and required extensions; local CLI PHP 8.3.36 and
  `pdo_mysql` do not verify the web runtime.
- Hostinger plan resource limits and supported deployment mechanism.
- Hostinger payslip parser/OCR runtime, private-storage, and scheduled-cleanup
  compatibility. Production uploads remain disabled until these are verified.
- PHPUnit 11.5 is selected as a development-only test runner and is compatible
  with verified local PHP 8.3.36. Hostinger PHP compatibility remains
  unverified; do not rely on PHPUnit in production or treat local verification
  as proof of Hostinger compatibility.
- Production deployment and rollback capabilities.

`004_payslip_review.sql` and the isolated local schema
`fintrack_t011_payslip_test` are proposed for future synthetic-only verification.
They have not been provisioned or applied. Provisioning or using this target
requires separate approval; it must not alter `fintrack_t009_test`,
`fintrack_t010_test`, or the application database. Future integration tests
must verify loopback host, exact schema, effective restricted account, active
roles, and schema-only grants before any write.

The synthetic migration/seed/cutover validation task remains required despite
the successful read-only connection probe. Hostinger-specific facts must be
verified before deployment choices rely on them. The absence of these facts is
not permission to guess.

## Phase 9 Reports Verification

The reports implementation covers currently persisted income, bill, budget,
transaction, and balance-snapshot records. It supports monthly, annual, and
inclusive custom-range periods; explicit income and bill date bases; exact IDR
totals; planned-versus-actual separation; previous-period comparison; and
owner-scoped drill-down. Transfer, card-payment, and void transactions remain
excluded from cash-flow totals. Due-date bills are counts because the Bill
model does not save an expected amount. The period validator enforces the
MySQL `DATE` lower bound (year 1000) before storing a selection.

The final focused reports suite passed **11 tests and 86 assertions**. The
opt-in `ReportWorkflowTest` was skipped because its isolated t010 configuration
is unavailable. The full PHPUnit suite passed **116 tests and 607 assertions**
with **6 skipped**: the account, bill, budget, other-income, report, and salary
MySQL workflows. No real MySQL report query or report fixture write was run.

Composer validation and configured PHP lint passed; Composer validation retains
the existing warning that no license is specified. `node --check
public/assets/js/app.js` and `git diff --check` passed. The repository-wide
`composer run format:check` still reports **16 unrelated existing files** in
the income-source, other-income, shared-layout, salary-fixture, and finance
test areas; it reports no remaining formatting changes in the Phase 9 report
files. Only Phase 9 files were formatted.

The synthetic reports fixture was exercised in VS Code integrated Chromium 150.
At 375x812, monthly, custom-range, and annual report views used one column with
no horizontal overflow; the custom-range income/bill date bases and period were
preserved in drill-down and its return link. At 1366x768, the report used two
columns with no horizontal overflow. Report filters had associated labels and
44px or larger targets. Keyboard checks confirmed visible focus, Enter
activation of the navigation toggle, Escape closure with focus returned to the
toggle, and onward focus to the labeled period field. These checks used only
synthetic fixture data and do not establish app-wide accessibility compliance.

For a read-only database preflight, `.env.testing` was loaded locally without
displaying credentials. The connection resolved to Laragon MySQL 8.4.3 on
`localhost:3306`, schema `fintrack_t009_test`, account
`fintrack_test@localhost`, and active role `NONE`. Grants were global `USAGE`
plus `ALL PRIVILEGES` scoped only to `fintrack_t009_test`, without grant option.
The listener was the local Laragon `mysqld.exe`. No database writes or DDL were
performed, and `010_report_periods.sql` was not applied. The report-only
integration settings are absent: `FINTRACK_REPORT_MYSQL_INTEGRATION`,
`FINTRACK_REPORT_DB_HOST`, `FINTRACK_REPORT_DB_PORT`,
`FINTRACK_REPORT_DB_DATABASE`, `FINTRACK_REPORT_DB_USERNAME`,
`FINTRACK_REPORT_DB_PASSWORD`, and `FINTRACK_REPORT_DB_CHARSET`.

To test the migration without changing the existing t009 schema or disrupting
earlier integration checks, provision a separate empty `fintrack_t010_test`
schema and dedicated `fintrack_t010_test@localhost` account with privileges
limited to that schema, no active roles, and no grant option. Apply
`001_initial_schema.sql`, `003_bills.sql`, then `010_report_periods.sql` only
there; inspect the resulting tables, indexes, foreign keys, and InnoDB storage.
Then run `ReportWorkflowTest` with its `FINTRACK_REPORT_MYSQL_INTEGRATION` flag
and `FINTRACK_REPORT_DB_*` settings. Keep `.env.testing` and the existing
`FINTRACK_MYSQL_INTEGRATION` workflows pointed at their verified t009 target.
T075 (real workflow consistency) and T080 (repository-query verification)
remain open until this separate database gate passes. T076's model and migration
implementation is present and unit-tested, but the migration remains unapplied.
