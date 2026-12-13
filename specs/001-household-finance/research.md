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

## Decision: Preserve any existing CSS/JavaScript stack, but none exists here

**Rationale**: The repository snapshot contains no CSS, JavaScript, package
manifest, or frontend configuration. The responsive interface must therefore
preserve existing conventions if they appear later, but no framework or asset
pipeline is selected from assumptions.

**Alternatives considered**:
- Assume a frontend framework: rejected because no existing stack exists.
- Add a framework without verified compatibility: rejected by the constitution.
- Use native iOS/Android: rejected by the clarified responsive-web requirement.

## Open Decisions Before Implementation

- Approved CSS/JavaScript approach, if the repository remains without an
  existing stack.
- Profile-photo formats and maximum file size.
- Password policy and whether password change revokes other sessions.
- Masking format and validation rule for bank/wallet identifiers.
- Formal accessibility standard and representative browser/viewport matrix.
- Logo source, brand colors, and required export formats.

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
