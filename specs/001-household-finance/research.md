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

Hostinger PHP/MySQL versions, extensions, resource limits, and plan capabilities
remain unverified. Hostinger-specific dependencies and deployment choices stay
blocked rather than assumed. Local facts do not establish production
compatibility.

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

## Decision: Require human review before saving extracted salary data

**Rationale**: Payslip layouts and line items change. Extraction is treated as
untrusted input; confidence and unknown fields are shown for correction and no
salary/component records are saved before explicit approval. Original document
retention remains optional.

**Alternatives considered**:
- Treat OCR output as authoritative: rejected because extraction can be wrong.
- Send payslips to a third party by default: rejected; provider and privacy
  choices must be explicit, and no transmission occurs absent that decision.
- Require original-document retention: rejected because retention is optional.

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

## Open Decisions Before Implementation

- Approved CSS/JavaScript approach, if the repository remains without an
  existing stack.
- Formal accessibility standard; representative responsive test sizes are
  fixed at 375x812 and 1366x768 CSS pixels.
- Logo source, brand colors, and required export formats.
- Private source workbook layouts, mapping decisions, and confirmed cutoff
  balances must be resolved outside the repository before the real seed is
  prepared. These are not blockers to synthetic schema/cutover testing.
- Payslip PDF/image formats and size limits, extraction/OCR engine, confidence
  thresholds, provider and privacy decision, and original retention duration.
- Supported unit catalog and any approved conversions for consumption analytics.
- Whether rental inventory may grow beyond one house and one apartment.

These choices are intentionally unresolved and must be decided or documented
as constraints before implementation; they must not be guessed.

## Validation Gates Before Implementation

The following facts are intentionally unresolved until the project owner
verifies them:

- Exact PHP version on Hostinger; local PHP CLI version is verified as 8.3.36.
- Hostinger MySQL version and required extensions; local 8.4.3 server
  connectivity is confirmed by a read-only query.
- Hostinger plan resource limits and supported deployment mechanism.
- PHPUnit 11.5 is selected as a development-only test runner and is compatible
  with verified local PHP 8.3.36. Hostinger PHP compatibility remains
  unverified; do not rely on PHPUnit in production or treat local verification
  as proof of Hostinger compatibility.
- Production deployment and rollback capabilities.

The synthetic migration/seed/cutover validation task remains required despite
the successful read-only connection probe. Hostinger-specific facts must be
verified before deployment choices rely on them. The absence of these facts is
not permission to guess.
