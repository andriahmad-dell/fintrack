# Implementation Plan: FinTrack Household Finance

**Branch**: `001-household-finance` | **Date**: 2026-12-14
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
extensions, resource limits, and Hostinger capabilities remain pre-implementation
validation constraints rather than assumptions.

## Technical Context

**Language/Version**: PHP; exact version to verify against Laragon and Hostinger

**Primary Dependencies**: Minimal PHP standard-library implementation; any
framework, PDF/text extractor, or OCR dependency requires verified compatibility
with the actual PHP and Hostinger constraints. Inspect the application assets
before UI work and preserve the existing CSS/JavaScript stack where practical.
No application code, CSS/JavaScript stack, or manifest was found in the
repository checkout; do not assume one. Workbook parsing belongs only to the
external private seed-preparation process and is not an application dependency.

**Storage**: MySQL; exact engine/version and required extensions to verify

**Testing**: Automated unit, integration, authorization, financial calculation,
synthetic SQL-seed idempotency/cutover/reconciliation/dashboard, payslip
extraction/review/privacy, consumption, rental cash-flow/double-counting,
responsive-layout, accessibility, and secure-file tests; runner selected after
PHP compatibility verification

**Target Platform**: Browser-based web application on the verified Hostinger
plan, with local Laragon development

**Project Type**: Single web application with server-rendered pages and
server-side validation, responsive for phone and desktop browsers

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
  server-side authorization, validation, and no secret exposure.
- [x] Account safety: multiple bank/digital-wallet accounts use masked
  identifiers and never store passwords, PINs, or full payment credentials.
- [x] Historical data integrity: the external private seed targets canonical
  schema, is idempotent, reconciles cutover balances, and never creates app
  importer UI or unreviewed balancing entries.
- [x] Payslip privacy: extracted fields and line items require review and
  approval; original retention is optional and third-party processing requires
  an explicit privacy/provider decision.
- [x] Household and rental accounting: consumption quantities are unit-aware;
  rental deposits remain distinct from income and linked cash movements are
  never counted twice.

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
│   ├── consumption/
│   ├── payslips/
│   ├── rentals/
│   ├── reports/
│   └── zakat/
├── http/
│   ├── controllers/
│   ├── middleware/
│   └── views/
│   │   ├── profile/
│   │   ├── accounts/
│   │   ├── consumption/
│   │   ├── payslips/
│   │   └── rentals/
├── persistence/
└── support/

public/
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
└── index.php

tests/
├── unit/
├── integration/
├── contract/
└── security/
```

**Structure Decision**: Use one server-side PHP web application with domain
services separated from HTTP and persistence. This preserves a simple first
release and keeps financial rules testable without selecting a framework.
Inspect and reuse existing CSS/JavaScript assets and conventions where
practical; the current repository snapshot contains no such assets or manifest,
so any new approach remains a documented planning choice. Separate domain areas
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

## Complexity Tracking

No constitution violations require exceptions. Exact environment verification
remains a mandatory planning gate, not a waived requirement.

Open implementation choices remain explicit and block dependent implementation
decisions:

- Existing CSS/JavaScript stack: none found in the repository snapshot; inspect
  before selecting a lightweight approach and preserve it where practical.
- Profile-photo formats and size limit: unresolved.
- Password policy and session invalidation: unresolved.
- Bank/wallet masking format and identifier validation: unresolved.
- Formal accessibility standard and browser/viewport matrix: unresolved.
- Logo source, brand colors, and export formats: unresolved.
- Historical workbook filenames, sheets, date conventions, formulas, and
  record mappings: these are inputs to the external private preparation step,
  not app implementation dependencies. The checked-out source data is not
  present and must not be added to the repository.
- Explicit cutoff date, per-account confirmed reference balances, prior
  confirmed snapshots for historical reconciliation, and source coverage remain
  inputs to private preparation; missing anchors and unexplained differences
  remain unresolved and do not authorize fabricated opening adjustments.
- Local PHP and MySQL runtimes are not present in the current checkout
  environment; MySQL-specific verification remains blocked until a local
  MySQL/MariaDB runtime is made available.
- Payslip extraction/OCR engine, supported formats/size, confidence thresholds,
  provider, privacy decision, and original retention policy: unresolved; no
  third-party transmission is permitted until an explicit decision is recorded.
- Standard consumption units and conversion rules: unresolved; incompatible
  units must not be compared or silently converted.
- Tenant personal/contact fields and retention/deletion policy: unresolved.
- Whether rental inventory may grow beyond one house and one apartment:
  unresolved; initial implementation scope remains the specified two properties.
