# Implementation Plan: FinTrack Household Finance

**Branch**: `001-household-finance` | **Date**: 2026-12-14
**Spec**: [spec.md](spec.md)

## Summary

Build a private, one-person household-finance web application for manual entry
and reviewed CSV/Excel imports. The application will preserve planned and actual
financial values, report in explicit periods, reconcile account snapshots,
and generate configurable, non-authoritative zakat estimates. It will provide a
polished branded responsive interface, secure profile management, and multiple
bank-account/digital-wallet records with masked identifiers.

The implementation direction is PHP with MySQL, local development through
Laragon, and deployment to the user's Hostinger plan. Exact runtime versions,
extensions, resource limits, and Hostinger capabilities remain pre-implementation
validation constraints rather than assumptions.

## Technical Context

**Language/Version**: PHP; exact version to verify against Laragon and Hostinger

**Primary Dependencies**: Minimal PHP standard-library implementation; any
framework or spreadsheet library requires verified compatibility. No existing
CSS/JavaScript stack or manifest was found in the repository snapshot.

**Storage**: MySQL; exact engine/version and required extensions to verify

**Testing**: Automated unit, integration, authorization, import, financial
calculation, responsive-layout, accessibility, and secure-file tests; runner
selected after PHP compatibility verification

**Target Platform**: Browser-based web application on the verified Hostinger
plan, with local Laragon development

**Project Type**: Single web application with server-rendered pages and
server-side validation, responsive for phone and desktop browsers

**Performance Goals**: Complete representative monthly review in 10 minutes;
import preview must return usable row-level feedback without silent truncation

**Constraints**: IDR precision, exact reconciliation, private-data isolation,
manual entry and CSV/Excel imports only, no bank credentials or bank integrations,
no native iOS/Android application, secure profile-photo handling

**Scale/Scope**: One authenticated household user, monthly and annual records,
bounded by the feature specification

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- [x] Privacy and security: authentication, server authorization, private-data
  isolation, secret configuration, and safe input/output are required.
- [x] Financial correctness: IDR, exact monetary arithmetic, explicit periods,
  traceability, and visible rejected/changed values are required.
- [x] Zakat: rates and assumptions remain configurable and estimates are
  non-authoritative.
- [x] Data integrity: imports are validated and previewed; duplicates require
  confirmation; source context is retained when useful.
- [x] Runtime compatibility: PHP/MySQL/Laragon/Hostinger are retained, with
  exact versions and plan capabilities as validation gates.
- [x] Testing: financial, validation, authorization, import, and security tests
  are required.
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
│   ├── imports/
│   ├── reports/
│   └── zakat/
├── http/
│   ├── controllers/
│   ├── middleware/
│   └── views/
│   │   ├── profile/
│   │   └── accounts/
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
The repository has no existing CSS/JavaScript stack to preserve; the responsive
interface will use a verified existing or standard CSS/JavaScript approach
selected during planning, not a guessed framework.

## Complexity Tracking

No constitution violations require exceptions. Exact environment verification
remains a mandatory planning gate, not a waived requirement.

Open implementation choices remain explicit:

- Existing CSS/JavaScript stack: none found; the approved approach is unresolved.
- Profile-photo formats and size limit: unresolved.
- Password policy and session invalidation: unresolved.
- Bank/wallet masking format and identifier validation: unresolved.
- Formal accessibility standard and browser/viewport matrix: unresolved.
- Logo source, brand colors, and export formats: unresolved.
