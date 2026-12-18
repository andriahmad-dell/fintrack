<!--
Sync Impact Report
- Version change: 0.0.0 -> 1.0.0
- Modified principles: template placeholders -> I. Privacy and Security First;
  II. Financial Correctness and Transparency;
  III. Configurable and Non-Authoritative Zakat Estimates;
  IV. Data Integrity and Safe Historical Seeding;
  V. Runtime and Hosting Compatibility;
  VI. Reliable Testing and Maintainable Implementation;
  VII. Safe GitHub-to-Hostinger Release Process;
  VIII. Focused Scope and Usable Experience
- Added sections: Additional Constraints; Development Workflow
- Removed sections: none
- Follow-up TODOs: RATIFICATION_DATE (original adoption date is unknown)
-->

<!--
Sync Impact Report
- Version change: 1.0.0 -> 2.0.0
- Modified principles: I. Privacy and Security First; IV. Data Integrity and
  Safe Historical Seeding; VI. Reliable Testing and Maintainable Implementation;
  VIII. Focused Scope and Usable Experience
- Amendment: remove the in-app CSV/Excel import obligation. Historical workbook
  data is prepared outside the application as a private, rerunnable SQL seed
  against the canonical MySQL schema. Preserve validation, idempotency,
  reconciliation, ownership, privacy, and financial-correctness requirements.
- Removed sections: none
- Follow-up TODOs: RATIFICATION_DATE (original adoption date is unknown)
-->

# FinTrack Constitution

## Core Principles

### I. Privacy and Security First

All account, salary, payslip, household expense, mortgage, bank balance, rental
income, goal, and donation data is sensitive personal financial data.

- Authentication is mandatory, and server-side authorization MUST prevent one
  user from accessing another user's records.
- Private data MUST NOT appear in public pages, URLs, error messages, analytics,
  or logs.
- The application MUST NOT store or request bank login credentials. Live
  financial entry is manual, except for the review-first payslip workflow.
  Historical spreadsheet preparation and SQL seeding occur outside the
  application and MUST use the canonical schema.
- Passwords, database credentials, encryption keys, API keys, and deployment
  secrets MUST remain out of source control and come from environment-specific
  configuration or the hosting platform's secret/configuration mechanism.
- Every input and state-changing action MUST be validated and authorized on the
  server, use safe database access patterns, encode output, and protect against
  common web request risks.
- The application MUST collect and retain only needed data and MUST provide a
  clear way to correct and delete user records.

Rationale: Financial records are high-impact personal data, so privacy and
authorization are acceptance requirements rather than optional hardening.

### II. Financial Correctness and Transparency

The initial currency is Indonesian rupiah (IDR), and amounts MUST be formatted
consistently for the Indonesian context. The application MUST NOT silently
convert currencies or infer exchange rates.

- Monetary values MUST NOT use floating-point arithmetic for storage or
  calculations. Rounding behavior MUST be defined and tested.
- Income, expense, balance, cash-flow, goal-progress, and report calculations
  MUST be traceable to saved records and the reporting period.
- User-entered and seeded records MUST NOT be silently altered or discarded.
  Validation errors MUST explain rejected or changed values.

Rationale: Financial results must remain precise and explainable because
silent conversion, rounding, or record loss can materially misstate a user's
finances.

### III. Configurable and Non-Authoritative Zakat Estimates

Income-zakat results are estimates for the user's review, not religious rulings,
official advice, or determinations of what the user owes.

- Applicable rates and calculation assumptions MUST be visible and configurable.
- Eligibility rules, thresholds, included income, deductions, and treatment of
  other earnings MUST NOT be hard-coded or silently assumed.
- Each estimate MUST show its inputs, assumptions, formula, period, and result
  together.
- Actual contributions MUST be recorded separately from estimates.
- New or changed calculation behavior MUST follow an explicitly specified
  assumption or rule; otherwise the behavior MUST remain configurable or the
  unresolved policy MUST be clarified during planning.

Rationale: Zakat policy is context-dependent, and estimates must remain
transparent and non-authoritative.

### IV. Data Integrity and Safe Historical Seeding

Every income, expense, account entry, goal contribution, and donation MUST have
an appropriate date or reporting month and category where applicable.

- Historical workbook data MUST be prepared outside the application as a
  private, rerunnable SQL seed targeting the canonical MySQL schema. No
  application or administrator workbook importer is in scope.
- The seed MUST use stable duplicate-prevention keys, preserve necessary
  provenance, and report conflicting payloads rather than silently overwrite
  existing canonical records.
- Seeded records MUST be assigned to the intended owner and explicit accounts.
  Missing dates/mappings, ambiguous transfers, duplicates, and unexplained
  reconciliation differences MUST be flagged; balancing entries MUST NOT be
  invented.
- Cutover balances MUST be confirmed per account at an explicit cutoff and
  checked using the application's actual account-balance calculation. Activity
  already represented in a cutover balance MUST NOT be applied twice.
- Plans, forecasts, subtotals, and snapshots MUST remain distinct from cash
  movements.
- Source data needed to explain a seeded record MUST be preserved where useful,
  but real workbooks, SQL payloads, and reconciliation reports MUST remain
  outside Git, fixtures, CI logs, and web-accessible paths.
- Reporting totals MUST remain consistent with saved records and MUST be tested
  for empty periods, refunds or corrections, and rounding boundaries.

Rationale: External historical seeding and corrections can introduce hidden
financial errors, so canonical rows must remain traceable, idempotent, and
reconciled without exposing source documents.

### V. Runtime and Hosting Compatibility

The application MUST use PHP and MySQL, local development MUST use Laragon, and
production deployment MUST target the user's Hostinger plan.

- Exact PHP, MySQL, extension, and resource-limit compatibility MUST be verified
  for local and production environments before implementation relies on them.
- Dependencies and hosting features MUST NOT be selected from assumptions.
  Planning MUST record verified version and plan capabilities.
- Local, test, and production configuration MUST remain separate so production
  credentials and data cannot be used or exposed during local development.

Rationale: Runtime and hosting constraints are deployment acceptance criteria,
not implementation details to guess.

### VI. Reliable Testing and Maintainable Implementation

Automated tests MUST cover financial calculations, validation, authorization,
synthetic seed idempotency/cutover/reconciliation, and other security-sensitive
behavior. Defect fixes MUST add regression tests.

- Relevant tests and checks MUST run before a task is considered complete or
  deployed.
- Any check that could not be run MUST be reported with the reason.
- Implementation MUST prefer simple, maintainable code and dependencies that
  fit verified Hostinger constraints.
- Established project conventions MUST be followed. Important setup steps and
  non-obvious financial rules MUST be documented.
- A feature MUST NOT be described as complete unless its acceptance criteria are
  met and important behavior is verified.

Rationale: Financial and security behavior requires repeatable evidence, and
maintainability keeps future changes safe.

### VII. Safe GitHub-to-Hostinger Release Process

The GitHub repository is the source of truth for application code. Production
deployment MUST use a GitHub-based automated workflow compatible with the
verified Hostinger plan.

- Deployment credentials and production configuration MUST remain outside the
  repository.
- Only the intended production branch or release MAY be deployed after required
  checks pass.
- Deployments MUST be observable, and a practical recovery or rollback procedure
  compatible with the hosting plan MUST be available.
- Destructive deployment, database, or Git operations MUST NOT run without a
  clear impact statement and preservation of user data.

Rationale: Automated, observable releases reduce accidental exposure and make
recovery possible when a deployment fails.

### VIII. Focused Scope and Usable Experience

The first release MUST focus on one person's household finances: salary, rental
and other income, bills, personal/family expenses, mortgage, account balances,
goals, monthly reports/dashboard, launch-time historical data established by
the private external SQL seed, and configurable income-zakat estimates with
contribution records. The app MUST NOT provide CSV/Excel workbook import.

- Direct bank integrations, investment trading, tax filing, multi-user
  collaboration, and other major scope expansions REQUIRE explicit user
  approval.
- Monthly workflows MUST be understandable and efficient.
- Totals, trends, categories, and goal progress MUST be presented clearly.
- Important assumptions and data limitations MUST remain visible.

Rationale: A narrow, understandable release protects users from scope-driven
complexity and keeps the household workflow usable.

## Additional Constraints

- The project MUST preserve existing repository structure and coding conventions
  where they exist.
- Environment facts not yet verified MUST be recorded as planning constraints,
  not guessed. These include exact PHP and MySQL versions, required extensions,
  resource limits, and Hostinger plan capabilities.
- No legal requirement or religious ruling MUST be inferred from the constitution.
  Any such requirement MUST be explicitly supplied and verified during planning.
- The constitution MUST NOT define feature specifications or implementation
  choices that belong in a plan.

## Development Workflow

- Specifications MUST identify acceptance criteria, sensitive data, security
  boundaries, and unresolved policy questions.
- Plans MUST verify runtime, hosting, dependency, and data-handling constraints
  before selecting an implementation approach.
- Tasks MUST be dependency-ordered and MUST include verification for changed
  financial, authorization, seed/cutover, and security behavior.
- Implementation and reviews MUST verify the constitution's principles and
  measurable checks. A review MUST identify any intentional exception and its
  approval.
- Relevant tests and checks MUST pass before completion or deployment. Failed,
  skipped, or unavailable checks MUST be reported.
- Defects MUST add regression tests, and deployment changes MUST include a
  recovery or rollback check compatible with the verified Hostinger plan.

## Governance

This constitution supersedes conflicting project practices. Specifications,
plans, tasks, implementation, and reviews MUST comply with it.

- Amendments require a documented rationale, an updated Sync Impact Report,
  a semantic version bump, and approval by the project owner.
- A MAJOR bump is required for incompatible governance or principle removals or
  redefinitions. A MINOR bump is required for new principles or materially
  expanded guidance. A PATCH bump is required for clarifications or
  non-semantic refinements.
- Any amendment that changes data handling, financial behavior, security,
  hosting, or release behavior MUST include a migration or rollout impact
  assessment when applicable.
- Compliance reviews MUST check the constitution before specification,
  planning, implementation, and deployment. Intentional exceptions require
  documented approval and a removal or remediation plan.
- Unresolved policy questions MUST remain explicit constraints or TODOs rather
  than guessed requirements.

**Version**: 2.0.0 | **Ratified**: TODO(RATIFICATION_DATE): original adoption date unknown | **Last Amended**: 2026-12-18
