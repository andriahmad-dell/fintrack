# Phase 0 Research

## Environment Verification Status

The local executable probe found no `php`, `mysql`, `mysqld`, or `composer`
command and no local MySQL/MariaDB Windows service. Docker Desktop's executable
is present, but its daemon was unavailable in the earlier environment check.
No production database was accessed. The Hostinger PHP/MySQL versions,
extensions, resource limits, and plan capabilities remain unverified; dependent
runtime and package choices remain blocked rather than assumed. The SQL
foundation migration may be authored with conservative MySQL syntax, but it
cannot be runtime-validated in this checkout.

## Decision: PHP/MySQL web application without an assumed framework

**Rationale**: The constitution requires PHP and MySQL, but exact PHP/MySQL
versions and extensions are not verified. A minimal PHP implementation avoids
choosing a framework or dependency that may exceed the verified Hostinger
constraints.

**Alternatives considered**:
- Framework-first implementation: rejected because framework compatibility
  cannot be verified from the repository.
- JavaScript-based application: rejected because the constitution requires PHP.
- Direct database access from presentation code: rejected because financial
  rules and authorization must be independently testable.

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

## Open Decisions Before Implementation

- Approved CSS/JavaScript approach, if the repository remains without an
  existing stack.
- Profile-photo formats and maximum file size.
- Password policy and whether password change revokes other sessions.
- Masking format and validation rule for bank/wallet identifiers.
- Formal accessibility standard and representative browser/viewport matrix.
- Logo source, brand colors, and required export formats.
- Private source workbook layouts, mapping decisions, and confirmed cutoff
  balances must be resolved outside the repository before the real seed is
  prepared. These are not blockers to synthetic schema/cutover testing.
- Payslip PDF/image formats and size limits, extraction/OCR engine, confidence
  thresholds, provider and privacy decision, and original retention duration.
- Supported unit catalog and any approved conversions for consumption analytics.
- Tenant personal/contact fields and retention/deletion policy.
- Whether rental inventory may grow beyond one house and one apartment.

These choices are intentionally unresolved and must be decided or documented
as constraints before implementation; they must not be guessed.

## Validation Gates Before Implementation

The following facts are intentionally unresolved until the project owner
verifies them:

- Exact PHP version available in Laragon and on Hostinger.
- Exact MySQL engine/version and required extensions.
- Hostinger plan resource limits and supported deployment mechanism.
- Compatible test runner version.
- Production deployment and rollback capabilities.

These gates must be documented in the plan or setup guide before dependencies
are selected. The absence of these facts is not permission to guess.
