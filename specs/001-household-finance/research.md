# Phase 0 Research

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

**Rationale**: Financial calculations, authorization, import validation, and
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

## Decision: Keep import review atomic

**Rationale**: The specification requires preview, correction/skip/cancel,
duplicate review, and no silent partial import. An approved batch will be
saved atomically only after the user confirms the mapping and rows.

**Alternatives considered**:
- Immediate row-by-row saving: rejected because partial imports are prohibited.
- Automatic duplicate handling: rejected because the user must decide.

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

## Decision: Treat historical Excel workbooks as one-time bootstrap sources

**Rationale**: Workbook data establishes persistent history for monthly budget
plans/actuals, salary, balances, dates, and notes. Preview, source/target
reconciliation, duplicate review, explicit approval, and atomic persistence
prevent historical records from being silently altered or imported twice. The
dashboard is derived from approved saved records, not from an uncommitted file.

**Alternatives considered**:
- Recurring synchronization from the workbooks: rejected by the one-time
  historical-bootstrap requirement.
- Direct save during parsing: rejected because user review and reconciliation
  must precede persistence.
- Guessing workbook layouts: rejected; actual workbooks were not present in the
  repository snapshot and mappings remain an implementation gate.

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
- Historical workbook filenames, sheets, header rows, formulas, date formats,
  and reconciliation rules; no workbook is present in the repository snapshot.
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
- Compatible test runner and spreadsheet reader versions.
- Production deployment and rollback capabilities.

These gates must be documented in the plan or setup guide before dependencies
are selected. The absence of these facts is not permission to guess.
