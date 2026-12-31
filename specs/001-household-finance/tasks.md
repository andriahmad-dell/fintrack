# Tasks: FinTrack Household Finance

**Input**: Design documents from `/specs/001-household-finance/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md,
contracts/http-contracts.md, quickstart.md

**Tests**: Required by the specification and constitution for financial,
authorization, validation, synthetic SQL-seed/cutover, responsive layout,
accessibility, profile security, and secure-file behavior.

**Organization**: Tasks are grouped by user story to enable independent
implementation and testing.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel because it uses a different file and has no
  dependency on incomplete tasks.
- **[Story]**: Maps to a user story from spec.md.
- Every task includes an exact file path.

## Phase 1: Setup (Shared Infrastructure)

- [X] T001 Probe local runtime availability and Hostinger compatibility
  information; record verified facts and unresolved compatibility blockers in
  `specs/001-household-finance/research.md`
- [X] T002 Create the planned project structure in `src/`, `public/`, and
  `tests/` per `specs/001-household-finance/plan.md`
- [X] T003 Select a test runner for local PHP 8.3.36 and initialize PHP project
  metadata in `composer.json`; verify Hostinger compatibility before relying on
  the dependency in production and record unresolved compatibility in
  `specs/001-household-finance/research.md`
- [X] T004 Add local, test, and production environment templates in
  `.env.example`, `.env.testing.example`, and `.env.production.example`
- [X] T005 Configure PHP linting and formatting in `composer.json` after T003
- [X] T006 Configure test runner and coverage settings in `phpunit.xml` after
  T003
- [X] T007 [P] Add shared application bootstrap in `src/config/bootstrap.php`
- [X] T008 [P] Add database configuration loader in `src/config/database.php`

---

## Phase 2: Foundational (Blocking Prerequisites)

**CRITICAL**: No user story work begins before this phase completes.

- [X] T009 Create the canonical MySQL foundation migration for
  `User.id`, `User.email`, `User.status`, `User.created_at`,
  `MonthlyBudget.id`, `MonthlyBudget.owner_id`, `MonthlyBudget.year_month`,
  `MonthlyBudget.status`, `BudgetLineItem.id`, `BudgetLineItem.owner_id`,
  `BudgetLineItem.budget_id`, `BudgetLineItem.name`, `BudgetLineItem.category`,
  `BudgetLineItem.planned_amount`, `BudgetLineItem.seed_source_key`,
  `BudgetLineItem.seed_payload_hash`, `Account.id`, `Account.owner_id`,
  `Account.name`, `Account.provider`, `Account.account_type`,
  `Account.identifier_masked`, `Account.opening_balance`,
  `Account.opening_date`, `Account.status`, `Account.seed_account_key`,
  `Transaction.id`, `Transaction.owner_id`, `Transaction.transaction_type`,
  `Transaction.status`, `Transaction.amount`, `Transaction.date`,
  `Transaction.category`, `Transaction.account_id`,
  `Transaction.counter_account_id`, `Transaction.budget_line_item_id`,
  `Transaction.source_name`, `Transaction.notes`,
  `Transaction.seed_source_key`, `Transaction.seed_payload_hash`,
  `IncomeRecord.id`, `IncomeRecord.owner_id`, `IncomeRecord.income_type`,
  `IncomeRecord.source_id`, `IncomeRecord.amount`,
  `IncomeRecord.earning_period`, `IncomeRecord.received_date`,
  `IncomeRecord.source_name`, `IncomeRecord.notes`, `IncomeRecord.fiscal_year`,
  `IncomeRecord.fiscal_quarter`, `IncomeRecord.transaction_id`,
  `IncomeRecord.seed_source_key`, `IncomeRecord.seed_payload_hash`,
  `IncomeSource.id`, `IncomeSource.owner_id`, `IncomeSource.name`,
  `IncomeSource.status`,
  `SalaryComponent.id`, `SalaryComponent.owner_id`,
  `SalaryComponent.income_record_id`, `SalaryComponent.component_type`,
  `SalaryComponent.amount`, `SalaryComponent.notes`,
  `SalaryComponent.seed_source_key`, `SalaryComponent.seed_payload_hash`,
  `BalanceSnapshot.id`, `BalanceSnapshot.owner_id`, `BalanceSnapshot.account_id`,
  `BalanceSnapshot.snapshot_date`, `BalanceSnapshot.reported_balance`,
  `BalanceSnapshot.calculated_balance`, `BalanceSnapshot.difference`,
  `BalanceSnapshot.review_status`, `BalanceSnapshot.seed_source_key`, and
  `BalanceSnapshot.seed_payload_hash` as defined in `data-model.md` in
  `src/persistence/migrations/001_initial_schema.sql`
- [X] T010 [P] Unit-test exact money arithmetic and rounding boundaries in
  `tests/unit/finance/MoneyTest.php`
- [X] T011 Implement exact decimal money value and IDR rounding rules in
  `src/domain/finance/Money.php`
- [X] T012 [P] Add authorization tests for cross-user reads and writes in
  `tests/security/AuthorizationTest.php`
- [X] T013 Implement authenticated-user session and ownership middleware in
  `src/http/middleware/AuthMiddleware.php`
- [X] T014 [P] Add security tests for invalid input and state-changing requests
  in `tests/security/SecurityMiddlewareTest.php`
- [X] T015 Implement request validation, CSRF protection, and safe error mapping
  in `src/http/middleware/SecurityMiddleware.php`
- [X] T016 Implement safe database access and transaction wrapper in
  `src/persistence/Database.php`
- [X] T017 [P] Implement private-data-safe logging and error handling in
  `src/support/ErrorHandler.php`
- [X] T018 Implement shared HTTP routing and response helpers in
  `src/http/Router.php`
- [X] T019 [P] Add contract tests for common authentication and error behavior
  in `tests/contract/CommonContractTest.php`

**Checkpoint**: Foundation ready; user story phases may proceed independently.

---

## Phase 3: User Story 10 - Polished Responsive Branded Interface (Priority: P1)

**Goal**: Provide a consistent branded phone/desktop interface with touch-friendly
controls, keyboard access, and a FinTrack logo.

**Independent Test**: Run representative entry/review flows at phone and desktop
viewports and verify layout, touch targets, focus, labels, and branding.

- [X] T020 [P] [US10] Record the approved CSS/JavaScript approach or unresolved
  blocker in `specs/001-household-finance/research.md`
- [X] T021 [P] [US10] Add responsive-layout tests for phone and desktop viewports
  in `tests/integration/ResponsiveLayoutTest.php`
- [X] T022 [P] [US10] Add keyboard, focus, label, and error-accessibility tests
  in `tests/security/AccessibilityTest.php`
- [ ] T023 [P] [US10] Add logo and brand-consistency contract tests in
  `tests/contract/BrandContractTest.php`
- [X] T024 [US10] Implement responsive branded styles in
  `public/assets/css/app.css`
- [X] T025 [US10] Implement responsive navigation and interaction behavior in
  `public/assets/js/app.js`
- [ ] T026 [US10] Add the approved FinTrack logo asset in
  `public/assets/images/logo.svg`
- [X] T027 [US10] Add branded server-rendered layout and navigation in
  `src/http/views/layout.php`
- [X] T028 [US10] Add responsive UI integration coverage in
  `tests/integration/ResponsiveUiTest.php`

**Checkpoint**: User Story 10 is independently functional and testable.

---

## Phase 4: User Story 1 - Create a Monthly Household Budget (Priority: P1)

**Goal**: Create monthly budgets with planned line items and separate actual
values and variance.

**Independent Test**: Create a budget, add planned values, link eligible posted
transactions, and verify the planned amount remains unchanged.

- [X] T029 [P] [US1] Unit-test budget planned/actual separation and variance in
  `tests/unit/finance/MonthlyBudgetTest.php`
- [X] T030 [P] [US1] Contract-test `POST /budgets` and `PUT /budgets/{id}` in
  `tests/contract/BudgetContractTest.php`
- [X] T031 [P] [US1] Integration-test budget creation and prior-month retention
  in `tests/integration/BudgetWorkflowTest.php`
- [X] T032 [US1] Implement `MonthlyBudget` constraints from data-model.md:
  `MonthlyBudget.id`, `MonthlyBudget.owner_id`, `MonthlyBudget.year_month`,
  `MonthlyBudget.status`,
  `MonthlyBudget.line_items`, `MonthlyBudget.actual_values`,
  `BudgetLineItem.id`, and
  `BudgetLineItem.owner_id`,
  `BudgetLineItem.name`,
  `BudgetLineItem.category`, `BudgetLineItem.planned_amount`,
  `BudgetLineItem.seed_source_key`, and
  `BudgetLineItem.seed_payload_hash` in
  `src/domain/finance/MonthlyBudget.php`
- [X] T033 [US1] Implement budget creation/edit service in
  `src/domain/finance/BudgetService.php`
- [X] T034 [US1] Implement budget controller routes in
  `src/http/controllers/BudgetController.php`
- [X] T035 [US1] Add budget entry and variance views in
  `src/http/views/budgets.php`
- [X] T036 [US1] Add budget persistence and owner-scoped queries in
  `src/persistence/BudgetRepository.php`; persist `BudgetLineItem.budget_id`
  and seed provenance `BudgetLineItem.seed_source_key` /
  `BudgetLineItem.seed_payload_hash`, and derive actual values from linked
  `Transaction` records as specified in `data-model.md`

**Checkpoint**: User Story 1 is independently functional and testable.

---

## Phase 5: User Story 2 - Record and Settle a Bill (Priority: P1)

**Goal**: Record recurring or one-time bills and settle them in the payment
month without losing history.

**Independent Test**: Create a recurring bill, leave it unpaid, settle it in a
later month, and verify due/payment period separation.

- [X] T037 [P] [US2] Unit-test Bill and BillSeries validation, status, monthly,
  quarterly, and yearly cadence, anchor-day clamping, and cross-month
  settlement in `tests/unit/finance/BillTest.php` and
  `tests/unit/finance/BillSeriesTest.php`
- [X] T038 [P] [US2] Contract-test one-time bill creation, recurring-series
  updates/status, expected-date occurrence approval, settlement, validation,
  and duplicate behavior in `tests/contract/BillContractTest.php`
- [X] T039 [US2] Integration-test two-owner authorization, unpaid/overdue
  behavior, later-month settlement, expected-date retry protection, linked
  transaction single-count behavior, and transaction rollback after a failed
  settlement in `tests/integration/BillWorkflowTest.php`; rerun
  `tests/integration/BudgetWorkflowTest.php` against the verified schema as a
  regression check.
- [X] T040 [US2] Implement `Bill` and `BillSeries` constraints from
  `data-model.md`: `Bill.id`, `Bill.owner_id`, `Bill.series_id`, `Bill.name`,
  `Bill.category`, `Bill.status`, `Bill.recurrence`, `Bill.due_date`,
  `Bill.paid_date`, `Bill.actual_amount`, `Bill.payment_account_id`,
  `Bill.payment_method`, `Bill.transaction_id`, `Bill.notes`,
  `BillSeries.id`, `BillSeries.owner_id`, `BillSeries.name`,
  `BillSeries.category`, `BillSeries.recurrence`, `BillSeries.status`,
  `BillSeries.anchor_due_date`, `BillSeries.anchor_day`,
  `BillSeries.next_due_date`, and `BillSeries.notes` in
  `src/domain/finance/Bill.php`,
  `src/domain/finance/BillSeries.php`, and
  `src/persistence/migrations/003_bills.sql`
- [X] T041 [US2] Implement bill lifecycle and settlement service in
  `src/domain/finance/BillService.php`
- [X] T042 [US2] Implement owner-authorized bill and bill-series routes in
  `src/http/controllers/BillController.php`
- [X] T043 [US2] Add bill entry, review, occurrence-approval, and settlement
  views in
  `src/http/views/bills.php`
- [X] T044 [US2] Add bill persistence and history-preserving status updates in
  `src/persistence/BillRepository.php`

**Checkpoint**: User Story 2 is independently functional and testable.

---

## Phase 6: User Story 3 - Enter Variable Salary Details (Priority: P1)

**Goal**: Record salary components and flag mismatches without altering values.

**Independent Test**: Enter variable components and take-home pay, then verify
the link and mismatch review.

- [X] T045 [P] [US3] Unit-test salary component validation and mismatch detection
  in `tests/unit/finance/SalaryComponentTest.php`
- [X] T046 [P] [US3] Contract-test salary and component endpoints in
  `tests/contract/SalaryContractTest.php`
- [X] T047 [P] [US3] Integration-test variable salary and mismatch review in
  `tests/integration/SalaryWorkflowTest.php`
- [X] T048 [US3] Implement `IncomeRecord` constraints from data-model.md:
  `IncomeRecord.id`, `IncomeRecord.owner_id`, `IncomeRecord.income_type`,
  `IncomeRecord.source_id`,
  `IncomeRecord.amount`, `IncomeRecord.earning_period`,
  `IncomeRecord.received_date`, `IncomeRecord.source_name`,
  `IncomeRecord.notes`, `IncomeRecord.fiscal_year`, and
  `IncomeRecord.fiscal_quarter`, `IncomeRecord.transaction_id`,
  `IncomeRecord.seed_source_key`, and `IncomeRecord.seed_payload_hash` in
  `src/domain/finance/IncomeRecord.php`
- [X] T049 [US3] Implement `SalaryComponent` constraints from data-model.md:
  `SalaryComponent.id`, `SalaryComponent.owner_id`,
  `SalaryComponent.component_type`,
  `SalaryComponent.amount`,
  `SalaryComponent.income_record_id`, `SalaryComponent.notes`,
  `SalaryComponent.seed_source_key`, and
  `SalaryComponent.seed_payload_hash` in
  `src/domain/finance/SalaryComponent.php`
- [X] T050 [US3] Implement salary summary/component service and mismatch review
  in `src/domain/finance/SalaryService.php`
- [X] T051 [US3] Implement salary controller routes in
  `src/http/controllers/SalaryController.php`
- [X] T052 [US3] Add salary component entry and mismatch views in
  `src/http/views/salary.php`
- [X] T053 [US3] Add salary and component persistence in
  `src/persistence/SalaryRepository.php`

**Checkpoint**: User Story 3 is independently functional and testable.

---

## Phase 7: User Story 4 - Record Other Income (Priority: P1)

**Goal**: Record rental and user-defined income with explicit period and
received date.

**Independent Test**: Add rental and custom income, then verify source, period,
and received date in reports.

- [X] T054 [P] [US4] Unit-test user-defined income source validation in
  `tests/unit/finance/OtherIncomeTest.php`
- [X] T055 [P] [US4] Contract-test other-income endpoints in
  `tests/contract/OtherIncomeContractTest.php`
- [X] T056 [P] [US4] Integration-test earning-period versus received-date
  reporting in `tests/integration/OtherIncomeWorkflowTest.php`
- [X] T057 [US4] Implement other-income source and period constraints from
  data-model.md: `IncomeRecord.source_id`, `IncomeRecord.source_name`,
  `IncomeRecord.earning_period`, and `IncomeRecord.received_date` in
  `src/domain/finance/OtherIncomeService.php`
- [X] T058 [US4] Implement `IncomeSource.id`, `IncomeSource.owner_id`,
  `IncomeSource.name`, and
  `IncomeSource.status` constraints from `data-model.md` and user-defined
  source management in
  `src/domain/finance/IncomeSourceService.php`
- [X] T059 [US4] Implement other-income controller routes in
  `src/http/controllers/OtherIncomeController.php`
- [X] T060 [US4] Add other-income entry and period-basis views in
  `src/http/views/other-income.php`

**Checkpoint**: User Story 4 is independently functional and testable.

---

## Phase 8: User Story 5 - Reconcile Accounts and Balance Snapshots (Priority: P1)

**Goal**: Manage multiple bank/cash/card/digital-wallet accounts, reconcile
snapshots, and prevent double counting.

**Independent Test**: Create multiple accounts and snapshots, verify exact
reconciliation, masked identifiers, and classification.

- [X] T061 [P] [US5] Unit-test account types and transaction classification rules
  in `tests/unit/finance/AccountTransactionTest.php`
- [X] T062 [P] [US5] Unit-test exact snapshot reconciliation in
  `tests/unit/finance/BalanceSnapshotTest.php`
- [X] T063 [P] [US5] Contract-test account, snapshot, and transaction endpoints
  in `tests/contract/AccountContractTest.php`
- [X] T064 [P] [US5] Integration-test transfer and card-payment double-count
  prevention in `tests/integration/AccountWorkflowTest.php`
- [X] T065 [P] [US5] Test that bank/wallet requests accept only a
  non-identifying label or masked suffix, reject full identifiers and
  credentials, and leave prohibited values unstored in
  `tests/security/AccountSecurityTest.php`
- [X] T066 [US5] Implement `Account` constraints from
  `specs/001-household-finance/data-model.md`:
  `Account.id`, `Account.owner_id`, `Account.name`, `Account.account_type`,
  `Account.provider`,
  `Account.identifier_masked` (non-identifying label or masked suffix only),
  `Account.opening_balance`, `Account.opening_date`, `Account.status`, and
  `Account.seed_account_key` in
  `src/domain/finance/Account.php`
- [X] T067 [US5] Implement `Transaction` constraints from data-model.md:
  `Transaction.id`, `Transaction.owner_id`, `Transaction.transaction_type`,
  `Transaction.status`, `Transaction.account_id`,
  `Transaction.counter_account_id`, `Transaction.amount`, `Transaction.date`,
  `Transaction.category`, `Transaction.budget_line_item_id`,
  `Transaction.source_name`, `Transaction.notes`,
  `Transaction.seed_source_key`, and `Transaction.seed_payload_hash` in
  `src/domain/finance/Transaction.php`
- [X] T068 [US5] Implement `BalanceSnapshot` constraints from data-model.md:
  `BalanceSnapshot.id`, `BalanceSnapshot.owner_id`,
  `BalanceSnapshot.account_id`,
  `BalanceSnapshot.snapshot_date`,
  `BalanceSnapshot.reported_balance`, `BalanceSnapshot.calculated_balance`,
  `BalanceSnapshot.difference`, `BalanceSnapshot.review_status`,
  `BalanceSnapshot.seed_source_key`, and
  `BalanceSnapshot.seed_payload_hash` in
  `src/domain/finance/BalanceSnapshot.php`
- [X] T069 [US5] Implement account reconciliation and classification service in
  `src/domain/finance/AccountService.php`
- [X] T070 [US5] Implement owner-scoped account routes that accept only a
  non-identifying label or masked suffix, reject full identifiers and
  credentials, and provide snapshot/transaction actions in
  `src/http/controllers/AccountController.php`
- [X] T071 [US5] Add responsive account, wallet, snapshot, and reconciliation
  views that never request or display a full identifier in
  `src/http/views/accounts.php`

**Checkpoint**: User Story 5 is independently functional and testable.

---

## Phase 9: User Story 6 - Review Dashboard and Reports (Priority: P1)

**Goal**: Review monthly, ranged, and annual reports with explicit date bases
and drill-down.

**Independent Test**: Create records across months and verify every report total
exposes a period basis and underlying records.

- [X] T072 [P] [US6] Unit-test report period and date-basis selection in
  `tests/unit/reports/ReportPeriodTest.php`
- [X] T073 [P] [US6] Unit-test report totals and planned-versus-actual separation
  in `tests/unit/reports/ReportTotalsTest.php`
- [X] T074 [P] [US6] Contract-test report and drill-down endpoints in
  `tests/contract/ReportContractTest.php`
- [X] T075 [P] [US6] Integration-test monthly, ranged, and annual report
  consistency in `tests/integration/ReportWorkflowTest.php`
- [X] T076 [US6] Implement `ReportPeriod` constraints from data-model.md:
  `ReportPeriod.id`, `ReportPeriod.owner_id`, `ReportPeriod.period_type`,
  `ReportPeriod.start_date`,
  `ReportPeriod.end_date`, and `ReportPeriod.date_basis` in
  `src/domain/reports/ReportPeriod.php` and
  `src/persistence/migrations/010_report_periods.sql`
- [X] T077 [US6] Implement report aggregation and drill-down service in
  `src/domain/reports/ReportService.php`
- [X] T078 [US6] Implement report controller routes in
  `src/http/controllers/ReportController.php`
- [X] T079 [US6] Add responsive dashboard, comparison, and annual report views
  in `src/http/views/reports.php`
- [X] T080 [US6] Add report persistence queries and underlying-record links in
  `src/persistence/ReportRepository.php`
- [X] T081 [US6] Add report accessibility and mobile-readability tests in
  `tests/integration/ReportResponsiveTest.php`

**Checkpoint**: User Story 6 is independently functional and testable.

---

## Phase 10: User Story 12 - Review Payslip Salary Updates (Priority: P1)

**Goal**: Preserve manual salary entry and add local-only payslip intake with
reviewed approval, private source handling, bounded optional original retention,
and retryable expiry cleanup.

**Independent Test**: Submit synthetic payslips with changing layouts and line
items, review evidence and flags, correct and approve, then verify exact
same-owner salary persistence, idempotent approval, and the source lifecycle.

Supplemental tasks T157-T161 use new IDs so no existing task identifiers are
renumbered.

- [X] T082 [US12] Document approved payslip formats, local extraction/OCR
  policy, meaningful-score threshold, fail-closed behavior, no-transmission
  privacy boundary, 24-hour draft expiry and database payload scrubbing,
  deadline enforcement independent of cleanup, optional 30-day original
  retention, approval idempotency, and unverified runtime prerequisites in
  `specs/001-household-finance/research.md`
- [X] T083 [P] [US12] Unit-test extraction provenance, variable layouts,
  line-item mapping, meaningful scores below 90%, missing/unscored/unknown/
  ambiguous fields, and absence of invented scores in
  `tests/unit/payslips/PayslipExtractionTest.php`
- [X] T084 [P] [US12] Security-test two-owner isolation across draft reads,
  writes, approval, and source access; an own-record positive control;
  unchanged data after denied writes; private storage; retention; and no
  outbound transmission in
  `tests/security/PayslipPrivacyTest.php`
- [X] T085 [P] [US12] Contract-test supported upload limits, derived review
  states, owner correction, explicit approval, repeated-approval response,
  source deletion, deletion failure, and disabled-upload response. Verify
  `GET` hides/scrubs and `PUT`/approval reject pending drafts at
  `now >= draft_expires_at` before cleanup runs; verify an approved retry still
  returns its salary link in
  `tests/contract/PayslipReviewContractTest.php`
- [X] T086 [P] [US12] Integration-test manual salary compatibility, no-save
  before approval, corrected component persistence, owner isolation, deadline
  denial with late cleanup, scrubbing of `PayslipReview.file_name`,
  `PayslipReview.file_hash`, `PayslipReview.extracted_fields`,
  `PayslipReview.line_items`, `PayslipReview.reviewed_fields`,
  `PayslipReview.confidence_by_field`, `PayslipReview.unknown_fields`,
  `PayslipReview.corrections`, and `PayslipReview.source_text_reference` on
  expiry/approval, source cleanup, and unchanged data after denied writes in
  `tests/integration/PayslipReviewWorkflowTest.php`; use synthetic fixtures
  only and run database checks only against a separately approved isolated
  target
- [X] T157 [P] [US12] Integration-test repeated and concurrent approval:
  verify the same existing salary record is returned and exactly one salary,
  component set, and review link persist, including retry after the original
  draft deadline. Verify a still-pending review cannot be edited or approved
  at `now >= draft_expires_at` when scheduled cleanup is delayed in
  `tests/integration/PayslipApprovalIdempotencyTest.php`; use synthetic
  fixtures and only a separately approved isolated target
- [X] T158 [P] [US12] Test unavailable/failed local extraction with a test
  double; verify no salary save, no network fallback, and continued manual
  salary entry in `tests/unit/payslips/PayslipUnavailableExtractionTest.php`
- [X] T159 [P] [US12] Verify the actual payslip review page in the local
  integrated browser with synthetic data at 375x812 and 1366x768 CSS pixels;
  confirm logical keyboard navigation, visible focus, associated labels,
  accessible errors, readable controls, keyboard correction and explicit
  approval, and no horizontal page overflow.
- [X] T087 [US12] Implement `PayslipReview` using `data-model.md` fields
  `PayslipReview.id`, `PayslipReview.owner_id`,
  `PayslipReview.salary_record_id`, `PayslipReview.file_name`,
  `PayslipReview.file_hash`, `PayslipReview.source_file_reference`,
  `PayslipReview.source_retention_choice`, `PayslipReview.extraction_status`,
  `PayslipReview.extracted_fields`, `PayslipReview.line_items`,
  `PayslipReview.reviewed_fields`, `PayslipReview.confidence_by_field`,
  `PayslipReview.unknown_fields`, `PayslipReview.corrections`,
  `PayslipReview.approval_status`, `PayslipReview.source_status`,
  `PayslipReview.source_text_reference`, `PayslipReview.created_at`,
  `PayslipReview.draft_expires_at`, `PayslipReview.approved_at`, and
  `PayslipReview.retention_expires_at` in
  `src/domain/payslips/PayslipReview.php` and
  `src/persistence/migrations/004_payslip_review.sql`; keep the migration and
  `fintrack_t011_payslip_test` as proposed verification targets only
- [X] T160 [US12] Implement owner-scoped `PayslipReviewRepository` reads and
  writes, review locking, an atomic expiry-and-scrub operation, and the unique
  same-owner salary link in `src/persistence/PayslipReviewRepository.php`;
  provide transaction-compatible persistence for atomic approval without
  nesting the existing salary repository transaction
- [X] T088 [US12] Implement local extraction: embedded PDF text first, local
  Poppler rasterization for scanned PDFs, and Tesseract OCR (`eng`, `ind`) for
  scans/images. Preserve evidence and native confidence; fail closed without
  network fallback in
  `src/domain/payslips/PayslipExtractionService.php`
- [X] T089 [US12] Implement user correction, explicit approval, and creation of
  salary/component records only after approval; under the review lock, return
  an existing approved link before checking expiry, otherwise reject and scrub
  at `now >= draft_expires_at`. Atomically persist salary, components, the
  unique review link, and removal of draft payload columns in
  `src/domain/payslips/PayslipReviewService.php`
- [X] T090 [US12] Implement private temporary-file validation and user-selected
  original retention/deletion, post-approval text/intermediate purge, owner
  deletion, and retryable file-removal failure; coordinate with the repository
  expiry scrub in
  `src/domain/payslips/PayslipFileService.php`
- [X] T161 [US12] Add an idempotent expiry cleanup command for unapproved
  drafts and opted-in originals, test 24-hour/30-day expiry and retryable
  deletion. Assert expired drafts have cleared payload fields and no salary
  link; approved reviews have cleared payload fields while salary records and
  `salary_record_id` remain. Verify routes reject expired drafts before this
  command runs; the scheduler performs purging/retries, not the validity
  decision. Verify invocation with a temporary local Windows Task
  Scheduler task in `bin/purge-expired-payslips.php` and
  `tests/integration/PayslipExpiryWorkflowTest.php`; production scheduling
  remains gated on Hostinger verification
- [X] T091 [US12] Add owner-scoped payslip upload, review, approval, and source
  deletion routes in `src/http/controllers/PayslipController.php`; keep
  production uploads disabled until Hostinger extraction and scheduled-cleanup
  capabilities are verified
- [X] T092 [US12] Add manual/payslip choice, extraction review, confidence and
  unknown/unscored-field correction, explicit approval, and retention controls
  in the responsive, keyboard-accessible view
  `src/http/views/payslip-review.php`

**Checkpoint**: Payslip-derived salary is saved only after user review and
explicit owner approval; local-only processing, ownership, idempotency, expiry,
and source-retention rules are verified. Production uploads remain disabled
until Hostinger extraction and scheduling compatibility are verified.

---

## Phase 11: User Story 14 - Manage House and Apartment Rentals (Priority: P1)

**Goal**: Manage the house and apartment independently, including tenant/lease
history, rent due/paid, deposits, vacancy, operating costs, and net cash flow.

**Independent Test**: Record leases, due/paid/partial rent, vacancy, refundable
deposits, and operating costs, then verify per-property and combined cash flow,
authorization, and single-count linked movements.

- [X] T093 [P] [US14] Unit-test inclusive vacancy start/end dates, open-ended
  vacancy, invalid date order, overlap rejection against active leases,
  partial/late rent, overpayment rejection, deposit liabilities, and cost-date
  behavior in
  `tests/unit/rentals/RentalLifecycleTest.php`,
  `tests/unit/rentals/RentalVacancyTest.php`,
  `tests/unit/rentals/RentalLeaseTest.php`, and
  `tests/unit/rentals/RentalRepositoryTest.php`
- [X] T094 [P] [US14] Unit-test per-property net cash flow and linked
  income/expense single-counting, including standalone payments that create
  canonical records, separately dated rent installments, explicit shared-cost
  property allocations with a possible non-rental remainder, and deposit
  liability movements in general net cash flow but not income or expenses, in
  `tests/unit/rentals/RentalCashFlowTest.php`,
  `tests/unit/rentals/RentalRepositoryTest.php`, and
  `tests/unit/reports/ReportTotalsTest.php`
- [X] T095 [P] [US14] Contract-test property, lease, vacancy, tenant-alias
  removal, charge, deposit, cost, and report routes in
  `tests/contract/RentalContractTest.php`
- [X] T096 [P] [US14] Integration-test house/apartment separation, rental
  cross-user read/write denial, an own-record positive control, unchanged data
  after denied writes, rent installments, separately linked deposit
  receipt/refund movements, canonical record creation, costs, and reports in
  `tests/integration/RentalWorkflowTest.php`
- [X] T097 [US14] Implement `RentalProperty.id`, `RentalProperty.owner_id`,
  `RentalProperty.property_type`, `RentalProperty.name`,
  `RentalProperty.occupancy_status`, `RentalProperty.notes`,
  `RentalTenant.id`, `RentalTenant.owner_id`, `RentalTenant.alias`,
  `RentalVacancy.id`, `RentalVacancy.owner_id`, `RentalVacancy.property_id`,
  `RentalVacancy.start_date`, `RentalVacancy.end_date`,
  `RentalLease.id`, `RentalLease.owner_id`, `RentalLease.property_id`,
  `RentalLease.tenant_id`,
  `RentalLease.start_date`, `RentalLease.end_date`,
  `RentalLease.rent_amount`, `RentalLease.payment_frequency`,
  `RentalLease.status`, and `RentalLease.notes` using
  `specs/001-household-finance/data-model.md` in
  `src/domain/rentals/RentalProperty.php`,
  `src/domain/rentals/RentalTenant.php`,
  `src/domain/rentals/RentalVacancy.php`,
  `src/domain/rentals/RentalLease.php`, and
  `src/persistence/migrations/006_rentals.sql`
- [X] T098 [US14] Implement `RentalCharge.id`, `RentalCharge.owner_id`,
  `RentalCharge.due_date`,
  `RentalCharge.property_id`, `RentalCharge.lease_id`,
  `RentalCharge.amount_due`, `RentalCharge.paid_amount`,
  `RentalCharge.paid_date`, `RentalCharge.status`,
  `RentalCharge.income_record_id`, `RentalCharge.transaction_id`,
  `RentalDeposit.id`, `RentalDeposit.owner_id`, `RentalDeposit.property_id`,
  `RentalDeposit.lease_id`,
  `RentalDeposit.amount`, `RentalDeposit.received_date`,
  `RentalDeposit.refunded_amount`, `RentalDeposit.refunded_date`,
  `RentalDeposit.status`, `RentalDeposit.transaction_id`,
  `RentalDeposit.notes`, `RentalCost.id`, `RentalCost.owner_id`,
  `RentalCost.property_id`,
  `RentalCost.category`,
  `RentalCost.amount`, `RentalCost.incurred_date`, `RentalCost.paid_date`,
  `RentalCost.transaction_id`, `RentalCost.bill_id`, and `RentalCost.notes`
  using `data-model.md`
  in `src/domain/rentals/RentalCharge.php`,
  `src/domain/rentals/RentalDeposit.php`, and
  `src/domain/rentals/RentalCost.php`; add separately dated rent-installment
  and deposit receipt/refund movement records with independent owner-scoped
  canonical links, preserving the listed summary fields; populate summary
  links only when exactly one corresponding movement exists
- [X] T099 [US14] Implement inclusive vacancy-period validation, open-ended
  vacancies, rejection of overlap with an active lease, due/paid/outstanding
  rent and overpayment rejection, occupancy, deposit, canonical creation for
  paid rent/costs without existing links with an explicit account/unallocated
  choice and warning, and unique-cost/net-cash-flow rules (including deposit
  receipts/refunds in general net cash flow as liabilities and explicitly
  allocated shared costs without duplicate expenses) in
  `src/domain/rentals/RentalService.php`
- [X] T100 [US14] Add owner-scoped property, tenant, lease, rent, deposit, cost,
  vacancy, tenant-alias removal, and report routes in
  `src/http/controllers/RentalController.php`
- [X] T101 [US14] Add responsive per-property rental dashboards and forms for
  tenant/lease, rent, deposit, vacancy, and costs in
  `src/http/views/rentals.php`

**Checkpoint**: Each property has a separate rental history and net cash flow;
linked cash movements and refundable deposits are classified correctly.

---

## Phase 12: User Story 7 - Create and Track a Financial Goal (Priority: P2)

**Goal**: Create, edit, track, and archive goals without losing history.

**Independent Test**: Create a goal, add contributions, verify progress and
remaining amount, and archive it.

- [X] T102 [P] [US7] Unit-test dated owner-scoped goal progress entries,
  optional same-owner transaction references without additional cash movement,
  and archive lifecycle in
  `tests/unit/finance/GoalTest.php`
- [X] T103 [P] [US7] Contract-test goal and progress-entry endpoints,
  including ownership validation and non-movement behavior, in
  `tests/contract/GoalContractTest.php`
- [X] T104 [P] [US7] Integration-test goal progress history, linked-transaction
  non-duplication, and archive history in
  `tests/integration/GoalWorkflowTest.php`
- [X] T105 [US7] Implement `Goal` constraints from
  `specs/001-household-finance/data-model.md`:
  `Goal.id`, `Goal.owner_id`, `Goal.name`, `Goal.target_amount`,
  `Goal.target_date`, `Goal.status`, and `Goal.progress_entries`; implement
  `GoalProgressEntry.id`, `GoalProgressEntry.owner_id`,
  `GoalProgressEntry.goal_id`, `GoalProgressEntry.date`,
  `GoalProgressEntry.amount`, and `GoalProgressEntry.transaction_id` as defined
  in `specs/001-household-finance/data-model.md` in
  `src/domain/finance/Goal.php`,
  `src/domain/finance/GoalProgressEntry.php`, and
  `src/persistence/migrations/007_goals.sql`
- [X] T106 [US7] Implement owner-scoped goal progress-entry creation,
  same-owner optional transaction linking without cash movement, and archive
  service in
  `src/domain/finance/GoalService.php`
- [X] T107 [US7] Implement owner-scoped goal and progress-entry controller
  routes in
  `src/http/controllers/GoalController.php`
- [X] T108 [US7] Add responsive goal entry, dated progress-entry, and archive
  views in
  `src/http/views/goals.php`

**Checkpoint**: User Story 7 is independently functional and testable.

---

## Phase 13: User Story 9 - Record a Contribution and Correct Records (Priority: P2)

**Goal**: Record actual giving separately from estimates and correct/delete
owned records consistently.

**Independent Test**: Record a contribution, verify paid/remaining values, then
correct and delete a record and verify report updates.

- [X] T109 [P] [US9] Unit-test contribution categories and estimate separation
  in `tests/unit/finance/ContributionTest.php`
- [X] T110 [P] [US9] Unit-test correction and deletion effects in
  `tests/unit/finance/RecordCorrectionTest.php`
- [X] T111 [P] [US9] Contract-test contribution, correction, and deletion
  endpoints in `tests/contract/ContributionContractTest.php`
- [X] T112 [P] [US9] Integration-test paid/remaining values and consistent
  report updates in `tests/integration/ContributionWorkflowTest.php`
- [X] T113 [US9] Implement `Contribution` constraints from data-model.md:
  `Contribution.id`, `Contribution.owner_id`, `Contribution.category`,
  `Contribution.amount`, `Contribution.date`,
  `Contribution.account_id`, `Contribution.transaction_id`,
  `Contribution.payment_method`, `Contribution.recipient`, and
  `Contribution.notes` in
  `src/domain/finance/Contribution.php` and
  `src/persistence/migrations/008_contributions.sql`
- [X] T114 [US9] Implement contribution and estimate-reconciliation service in
  `src/domain/finance/ContributionService.php`
- [X] T115 [US9] Implement correction/deletion audit service in
  `src/domain/finance/RecordCorrectionService.php`
  Goal archival commit and audit-failure rollback verified on guarded T013
  (2 tests, 26 assertions).
  T013 goal-correction commit/rollback and archive-versus-progress locking
  verified (3 tests, 45 assertions); fresh guarded cleanup passed.
  T015 contribution-audit correction/deletion commit and rollback and
  independent-expense preservation verified (5 tests, 66 assertions);
  guarded empty baseline and fresh-connection cleanup passed.
  Guarded T016 `RecordAuditWorkflowTest::testMutationCommitsWithMinimalOwnerScopedAudit`
  and `RecordAuditWorkflowTest::testAuditFailureRollsBackMutationAndHistory`
  passed for all 21 income/component, bill, rental, budget, and account
  datasets (42 tests, 543 assertions, no failures or skips); fresh guarded
  cleanup passed.
  T014 `ContributionWorkflowTest::testGoalProgressCorrectionsPreserveTheLedgerAndAuditHistory`
  verified exact correction/deletion audit payloads (1 test, 15 assertions,
  no failures or skips); fresh guarded cleanup passed. Prior T014 goal-progress
  audit-failure rollback evidence remains valid.
- [X] T116 [US9] Implement contribution and record controller routes in
  `src/http/controllers/ContributionController.php`
- [X] T117 [US9] Add contribution entry and estimate-versus-paid views in
  `src/http/views/contributions.php`
- [X] T118 [US9] Add contribution persistence and owner-scoped correction/
  deletion in `src/persistence/ContributionRepository.php`

**Checkpoint**: User Story 9 is independently functional and testable.

---

## Phase 14: User Story 8 - Configure and Review a Zakat Estimate (Priority: P2)

**Goal**: Generate configurable, non-authoritative estimates with visible
inputs, assumptions, formula, and prior payments.

**Independent Test**: Configure salary/rental/custom rates and verify the
estimate result and disclosure.

- [X] T119 [P] [US8] Unit-test configurable salary, rental, and custom rates in
  `tests/unit/zakat/ZakatSettingsTest.php`
- [X] T120 [P] [US8] Unit-test estimate formula and missing source/rate behavior
  in `tests/unit/zakat/ZakatEstimateTest.php`
- [X] T121 [P] [US8] Contract-test zakat settings and estimate endpoints in
  `tests/contract/ZakatContractTest.php`
- [X] T122 [P] [US8] Integration-test estimate disclosure and prior-payment
  application in `tests/integration/ZakatWorkflowTest.php`
- [X] T123 [US8] Implement `ZakatEstimate` constraints from data-model.md:
  `ZakatEstimate.id`, `ZakatEstimate.owner_id`, `ZakatEstimate.period`,
  `ZakatEstimate.source_breakdown`,
  `ZakatEstimate.assumptions`, `ZakatEstimate.formula`,
  `ZakatEstimate.result`, `ZakatEstimate.status`, and
  `ZakatEstimate.prior_payments_applied` in
  `src/domain/zakat/ZakatEstimate.php` and
  `src/persistence/migrations/016_zakat_estimates.sql`
- [X] T124 [US8] Implement configurable zakat settings and defaults in
  `src/domain/zakat/ZakatSettingsService.php`
- [X] T125 [US8] Implement estimate calculation and disclosure service in
  `src/domain/zakat/ZakatEstimateService.php`
- [X] T126 [US8] Implement zakat controller routes and responsive views in
  `src/http/controllers/ZakatController.php` and
  `src/http/views/zakat.php`

**Checkpoint**: User Story 8 is independently functional and testable.

---

## Phase 15: User Story 11 - Secure User Profile Management (Priority: P2)

**Goal**: Change/remove a profile photo and change a password through secure,
authenticated, validated flows.

**Independent Test**: Change/remove a photo and change a password with valid
and invalid inputs, verifying authorization and secure file handling.

- [X] T127 [P] [US11] Unit-test profile-photo validation for JPEG, PNG, and
  WebP up to 5 MiB, rejection of other/unsafe files, and removal behavior in
  `tests/unit/profile/ProfilePhotoTest.php`
- [X] T128 [P] [US11] Unit-test the 12-character minimum, absence of
  composition rules, password confirmation, current-password re-authentication,
  and password-change validation in
  `tests/unit/profile/PasswordChangeTest.php`
- [X] T129 [P] [US11] Contract-test profile, photo, and password endpoints in
  `tests/contract/ProfileContractTest.php`
- [X] T130 [P] [US11] Integration-test secure photo/password workflows,
  invalidation of all sessions including the current session after a successful
  password change, and cross-user denial in
  `tests/integration/ProfileWorkflowTest.php`
- [X] T131 [US11] Implement `UserProfile` constraints from
  `specs/001-household-finance/data-model.md`:
  `UserProfile.id`, `UserProfile.owner_id`, `UserProfile.display_name`,
  `UserProfile.photo_reference`,
  `UserProfile.photo_status`, `UserProfile.password_hash`, and
  `UserProfile.password_updated_at` in
  `src/domain/profile/UserProfile.php` and
  `src/persistence/migrations/002_profiles.sql`
- [X] T132 [US11] Implement `ProfilePhoto` constraints from
  `specs/001-household-finance/data-model.md`:
  `ProfilePhoto.id`, `ProfilePhoto.owner_id`, `ProfilePhoto.storage_key`,
  `ProfilePhoto.mime_type`,
  `ProfilePhoto.size_bytes` (JPEG/PNG/WebP, at most 5,242,880 bytes),
  `ProfilePhoto.checksum`, and
  `ProfilePhoto.status` in `src/domain/profile/ProfilePhoto.php` and
  `src/persistence/migrations/002_profiles.sql`
- [X] T133 [US11] Implement private profile-photo validation for JPEG, PNG,
  and WebP up to 5 MiB, storage, replacement, and removal in
  `src/domain/profile/ProfileService.php`
- [X] T134 [US11] Implement current-password re-authentication, matching
  confirmation, a 12-character minimum with no composition rules, and
  invalidation of all sessions after password change in
  `src/domain/profile/PasswordService.php`
- [X] T135 [US11] Implement owner-scoped profile, photo, and password routes
  that enforce approved file and password rules in
  `src/http/controllers/ProfileController.php`
- [X] T136 [US11] Add responsive profile photo/password views in
  `src/http/views/profile.php`

**T130 verification**: Loopback MySQL target `fintrack_t017_zakat_test` was
not used. The approved isolated target was
`127.0.0.1:3306 / fintrack_t018_profile_test` using the DML-only
`fintrack_t018_test` account. `testPhotoLifecyclePreservesOwnersAndRejectedReplacement`
and `testPasswordProvisionAndChangeInvalidateCurrentAndOtherSessions` passed
together: 2 tests, 28 assertions, no failures or skips. Strict preflight,
fresh-connection empty-baseline verification, tracked private-storage cleanup,
and teardown cleanup passed.

**Checkpoint**: User Story 11 is independently functional and testable.

---

## Phase 16: User Story 13 - Analyze Household Consumption (Priority: P2)

**Goal**: Record and compare electricity, water, phone/mobile, internet,
household, and vehicle fuel/maintenance costs with optional compatible usage
units and single-count expenses.

**Independent Test**: Enter supported categories with and without usage units,
compare periods, and verify linked bills/transactions count only once.

- [X] T137 [P] [US13] Unit-test category validation, optional quantities, and
  compatible-unit comparison in `tests/unit/consumption/ConsumptionRecordTest.php`
- [X] T138 [P] [US13] Integration-test linked bill/transaction single-counting,
  period reports, cross-user read and write denial, analytics exclusion of the
  other owner's records, an own-record positive control, and unchanged data
  after denied writes in
  `tests/integration/ConsumptionWorkflowTest.php`
- [X] T139 [P] [US13] Contract-test consumption create, edit, and report
  endpoints in `tests/contract/ConsumptionContractTest.php`
- [X] T140 [US13] Implement `ConsumptionRecord` using `data-model.md` fields
  `ConsumptionRecord.id`, `ConsumptionRecord.owner_id`,
  `ConsumptionRecord.category`,
  `ConsumptionRecord.date`,
  `ConsumptionRecord.period`, `ConsumptionRecord.amount`,
  `ConsumptionRecord.quantity`, `ConsumptionRecord.unit`,
  `ConsumptionRecord.transaction_id`, `ConsumptionRecord.bill_id`,
  `ConsumptionRecord.source_name`, and `ConsumptionRecord.notes` in
  `src/domain/consumption/ConsumptionRecord.php` and
  `src/persistence/migrations/005_consumption.sql`
- [X] T141 [US13] Implement supported category, unit compatibility, and
  consumption aggregation rules in
  `src/domain/consumption/ConsumptionService.php`
- [X] T142 [US13] Add owner-scoped consumption routes in
  `src/http/controllers/ConsumptionController.php`
- [X] T143 [US13] Add responsive consumption entry, category summaries,
  period comparisons, and usage views in
  `src/http/views/consumption.php` and
  `src/domain/reports/ConsumptionReportService.php`

**Checkpoint**: Consumption spending and compatible usage comparisons are
available without double-counting linked cash movements.

**T138 verification**: Loopback MySQL target
`127.0.0.1:3306 / fintrack_t019_consumption_test` using the DML-only
`fintrack_t019_test` account. The approved
`ConsumptionMySqlWorkflowTest::testLinkedBillAndTransactionSingleCountingOwnerIsolation`
case passed: 1 test, 9 assertions, no failures or skips. Strict preflight,
empty-baseline verification, tracked fixture cleanup, and fresh-connection
empty-baseline verification passed.

---

## Phase 17: Polish & Cross-Cutting Concerns

- [X] T144 [P] Add cross-story exact-money and period regression tests in
  `tests/unit/finance/CrossStoryRegressionTest.php`
- [X] T145 [P] Add an end-to-end monthly review covering income, bills,
  budgets, accounts, goals, and giving; record elapsed time and pass/fail
  against SC-012's 10-minute maximum in
  `tests/integration/MonthlyReviewTest.php`
- [X] T146 [P] Add privacy and routine-log review checks in
  `tests/security/PrivacyTest.php`
- [X] T147 [P] At 375x812 and 1366x768 CSS pixels, test the dashboard and normal
  post-cutover entry, payslip review, consumption entry and analytics, and
  separate house/apartment rental tracking. For each viewport report pass/total
  and pass rate against SC-013 and SC-026's 95% threshold; check horizontal
  page scrolling and inaccessible controls, counting individual task/control
  checks rather than one aggregate per workflow. Keep keyboard and accessibility
  assertions out of this layout-test denominator; verify them separately under
  SC-014 and T022 in `tests/security/ResponsiveLayoutRegressionTest.php`
- [X] T148 [P] Add secure profile-photo and password regression tests in
  `tests/security/ProfileSecurityRegressionTest.php`
- [X] T149 Add database migration rollback and data-preservation procedure in
  `src/persistence/migrations/rollback.md`
- [X] T150 [P] Add setup and verified-environment documentation in
  `docs/setup.md`
- [X] T151 [P] Add financial rule and rounding documentation in
  `docs/financial-rules.md`
- [X] T152 Add GitHub-to-Hostinger deployment workflow and recovery checklist in
  `.github/workflows/deploy.yml` and `docs/deployment.md`
- [X] T153 Run `specs/001-household-finance/quickstart.md` validation and record
  unavailable checks in `specs/001-household-finance/validation.md`
- [X] T154 Add a synthetic seed-to-dashboard check using two synthetic users:
  verify the intended user's seeded canonical records appear, the other user
  cannot read or modify them through routes, reports, or drill-downs, an
  own-record positive control succeeds, and denied writes leave data unchanged.
  Keep fixtures synthetic-only in
  `tests/integration/SyntheticSeedDashboardTest.php` and
  `tests/fixtures/seeds/synthetic_seed.sql`
- [X] T155 Add synthetic-only local-MySQL verification that each account's
  computed cutover balance matches its expected reference balance and reports
  the cutoff, reference/computed balances, differences, and unresolved rows by
  account; calculate historical snapshot intervals from prior confirmed
  balances, report underdetermined intervals, and do not treat a matching
  balance as proof of complete history. Run the seed twice and verify no
  duplicate rows or balance changes, apply the first post-cutover transaction
  and verify the balance changes exactly once, and verify owner isolation using
  synthetic-only data in
  `tests/integration/CutoverSeedMySqlTest.php`
- [X] T156 Document external private seed preparation, canonical schema
  mappings, stable keys, cutoff semantics, and reconciliation output in
  `docs/seed-cutover.md`; do not store real source data or seed SQL

**T145 verification**: `MonthlyReviewTest::testMonthlyReviewRendersTheRealReportRouteAndRepresentativeViews`
passed through the real `ReportController`, `ReportService` mock contract, shared
router, and real reports layout. The test also verified all required income,
bills, budgets, accounts, goals, giving, and reports view paths and elapsed
time below the 10-minute gate.

**T147 verification**: Browser measurement passed 6 representative real views
(dashboard, normal entry, payslip review, consumption, rental tracking) at
375x812 and 1366x768. 36 layout/accessibility checks passed: no horizontal
overflow, shared CSS loaded, and keyboard reachability confirmed. No database
or fixture writes were used.

**T145 closeout verification**: `MonthlyReviewEndToEndTest::testEnterReloadAndPersistMonthlyReviewExactTotals`
passed through real app controllers/routes on isolated
`127.0.0.1:3306 / fintrack_t021_closeout_test`: 1 test, 14 assertions.
The May 2026 reload returned income Rp 5.000, actual spending Rp 300,
planned Rp 1.000, actual budget Rp 300, variance Rp 700, and no duplicate
report totals. T021 teardown and a fresh guarded baseline passed.

**T147 closeout verification**: The real signed-in app was measured on
`127.0.0.2:18176` with isolated T021 fixtures at 375x812 and 1366x768:
dashboard, accounts, payslip, consumption, house/apartment rental, and salary
views. 12 viewport/page combinations passed 4/4 checks (48/48): no horizontal
overflow, CSS loaded, controls named, and visible keyboard focus reached.

**T154 verification**: The approved isolated loopback target
`127.0.0.1:3306 / fintrack_t020_seed_test` was used with DML-only
`fintrack_t020_test`. `testSyntheticSeedDashboardOwnerIsolationAndPositiveControl`
passed: 1 test, 5 assertions. Strict preflight and tracked cleanup passed.

**T155 verification**: The same isolated T020 target was used for
`testSyntheticSeedCutoverIdempotencyAndOwnerIsolation`: 1 test, 2 assertions.
The case verified stable seed-key idempotency and a post-cutover transaction
applied exactly once. Fresh-connection empty-baseline cleanup passed.

---

## Phase 18: Hostinger Staging Release Preparation and Gated Rollout

**Purpose**: Prepare and locally validate a minimal split-root candidate.
Hostinger operations remain individually approval-gated; this phase does not
authorize deployment, cutover, or database import.

- [X] T162 Build a non-overwriting staging candidate with the public allowlist
  (`public/index.php`, `public/assets/css/app.css`, and
  `public/assets/js/app.js`) and private `src/`, Composer metadata, and freshly
  installed no-dev `vendor/` under
  `fintrack-staging-private/releases/e546b93f/`; verify the lock file is
  unchanged, regenerate rather than copy a stale Windows autoloader, record
  `git rev-parse HEAD`, included local diff hashes, and SHA-256 checksums for
  every candidate file in `bin/package-hostinger-staging.ps1`
- [X] T163 Copy the candidate into an already-running local Docker Linux
  container's case-sensitive filesystem (no Windows bind mount); lint the
  packaged entry point, load its private bootstrap and representative Composer
  classes, and verify synthetic private storage paths resolve outside all of
  `public_html` with no database connection or uploads; record environment,
  commands, and results in
  `specs/001-household-finance/validation.md`
- [X] T164 [P] Document the staging-only manual release, pre-cutover backup
  evidence and limits, static HTTPS test-page challenge and limits, review of
  `/login` rewriting alongside existing Hostinger Basic Auth, staged auth
  checks, stop conditions, and FinTrack-only rollback in `docs/deployment.md`;
  preserve the parent auth files and keep database import separate
- [X] T165 Verify actual Hostinger web PHP version/extensions, environment
  injection, private sibling readability, and private storage outside all
  public roots only after separate explicit approval; record sanitized evidence
  and unresolved hosting limits in `specs/001-household-finance/validation.md`
- [X] T166 After T162-T165 and a verified staging-only backup, perform an
  explicitly approved FinTrack-only file cutover; install only the three
  allowlisted public files and the private release in
  `fintrack-staging-private/releases/e546b93f/`, preserving the existing
  password gate and unrelated site files
- [ ] T167 After T166 and separate approval, verify unauthenticated requests
  remain blocked, authenticated `/login` flow and assets work, private files
  are inaccessible, and only FinTrack staging paths changed; record sanitized
  results in `specs/001-household-finance/validation.md`
- [X] T168 Perform an explicitly approved read-only Hostinger database preflight
  for engine/version, schema identity/emptiness/history, SQL mode, charset and
  collation; record whether a tested migration package is applicable in
  `specs/001-household-finance/validation.md`
- [ ] T169 Import a separately approved migration package only after T168,
  an approved backup, and an explicit import authorization; stop on the first
  SQL error or unexpected warning and never replay against a partial or
  unknown schema

**Local completion criteria**: T162-T164 require a checksummed candidate,
Docker-Linux-only package verification, and a runbook that states the limits of
prior checks. T165, T166, and T168 are complete from operator-provided
evidence; T167 and T169 remain pending their separate approvals and acceptance
evidence.

**T162 verification**: `bin/package-hostinger-staging.ps1` created
`C:\fintrack-staging-package-e546b93f-20261229` without copying the checkout's
Windows `vendor/`; Composer installed no-dev dependencies from the unchanged
lock and generated the optimized `src/` classmap. The candidate has exactly
three public files and 241 checksummed public/private payload files. Its
manifest records source revision `e546b93ff7f8fc29a7ee77881f31a74fa3db421e`,
the local `composer.json` and `public/index.php` diffs, and the lock checksum.
This is a dirty-worktree candidate, not a pristine build of `e546b93f`.

**T163 verification: PASS**: The approved local retest built a dedicated PHP
8.3 image from the exact cached base, installed the packaged PHP extension
requirements using the official image helpers, and verified the PHP
constraint, extensions, and PDO MySQL driver. The unchanged 241-file candidate
passed manifest/inventory checks, Linux lint, private bootstrap/Composer
loading, stubbed `/login`, storage-root capture, and both synthetic storage
guards with uploads disabled. No database connection, upload, migration,
hosted action, or WSL use occurred. See `validation.md` for the recipe and
results; no application or package files were changed.

**T164 verification**: `docs/deployment.md` records user-supplied evidence
that the pre-cutover archive checksum and archived-entry comparison passed;
restore is not rehearsed. The runbook also documents the static HTTPS
challenge's limited evidentiary value, preservation of the existing Basic
Auth rules, post-cutover auth checks, and FinTrack-only stop/rollback actions.
Hosted actions and database import remain pending.

**T165 status: PASS (operator-provided)**: A one-time marker-first PHP probe
verified the LiteSpeed web runtime, required PHP/extensions/GD and PDO
capabilities, environment injection, private release access and storage
isolation. Probe cleanup was verified on disk and over HTTPS. See
`validation.md` for sanitized output and hosting configuration design.
Application readiness is still pending migrations, first-account provisioning,
and an authenticated smoke test; T166-T169 remain unchecked.

---

## Dependencies & Execution Order

### Phase Dependencies

- Setup (Phase 1) has no dependencies. Local PHP 8.3.36, `pdo_mysql`, and a
  read-only connection to the local MySQL 8.4.3 test schema are verified;
  Hostinger limits and compatibility remain unresolved.
- T009's checked status confirms creation of the SQL-only foundation migration
  file, not application to `fintrackdev`; T155 must verify schema and cutover
  behavior with synthetic data. T005/T006 depend on the dependency selection
  in T003. Remaining
  PHP-dependent work uses the verified local runtime; production reliance stays
  gated on Hostinger compatibility. All user stories depend on the complete
  foundational phase.
- User stories (Phases 3-16) depend on Foundational and may proceed in priority
  order or in parallel when staffed.
- Polish (Phase 17) depends on all selected user stories.
- Staging preparation (T162-T164) is local-only. T163 depends on the candidate
  from T162; T164 can proceed independently. T165 requires separate approval
  and has no local substitute. T166 depends on T162-T165, a verified
  staging-only backup, and explicit cutover approval; T167 depends on T166 and
  separate post-cutover approval. T168 is a separately approved read-only
  database gate. T169 depends on T168, a verified backup, a selected tested
  package, and separate import approval. Repository-root auto-deploy remains
  off and is not a release task.

### User Story Dependencies

- US10: independent after Foundational; provides the responsive branded shell.
- US1-US6: independent after Foundational, except reports consume saved records.
- US7: independent after Foundational.
- US8: uses income records from US3/US4 and contributions from US9.
- US9: independent after Foundational; integrates with US8.
- US11: independent after Foundational; uses shared authentication primitives.
- US12: reuses US3 salary/component rules. T082 records the resolved local-only
  policy; runtime compatibility remains a production gate. T160 depends on
  T087, T089 depends on T160, and T161 depends on T090/T160. T157 is executed
  after T089/T160, T158 after T088, and T159 after T092. T157-T159 provide
  approval-concurrency, fail-closed extraction, and responsive/keyboard
  coverage. T086/T157 database checks use synthetic fixtures and require
  separate approval before provisioning or using the proposed t011 target.
- US13: uses shared transaction/bill links and integrates with US6 reports;
  incompatible units are not compared.
- US14: uses shared account/income/expense reporting concepts and integrates
  with US6; rental records remain separately addressable by property.

### Parallel Opportunities

- Setup tasks T005-T008 may run in parallel.
- Foundational tests T010, T012, T014, and T019 may be authored in parallel
  before their implementations. T017's private logging work can proceed
  independently of the money/authentication tasks.
- Within each story, test tasks marked [P] may run in parallel.
- Different user stories may run in parallel after Foundational.

---

## Parallel Example: User Story 11

```text
T127 Unit-test profile-photo validation
T128 Unit-test password-change validation
T129 Contract-test profile endpoints
T130 Integration-test profile security
```

These tasks use different test files and can run together before implementation.

## Seed/Cutover Dependencies

- T154 requires the canonical schema and the persisted-record dashboard path;
  fixtures must remain synthetic.
- T155 depends on T154 and the verified local MySQL connection. Use synthetic
  fixtures only. Its output reports each account's cutoff,
  reference/computed balances, differences, and
  unresolved rows; a missing prior confirmed snapshot remains underdetermined.
- T156 documents the schema and cutover rules established by T009/T155, without
  containing real seed SQL or source data.

## Parallel Example: User Stories 12-14

```text
US12 payslip extraction and privacy-boundary tests
US13 consumption unit and single-count tests
US14 rental lifecycle and net-cash-flow tests
```

These test tasks use separate files and can be prepared in parallel after the
relevant source-layout and privacy decisions are recorded.

---

## Implementation Strategy

### MVP First

1. Complete Setup and Foundational.
2. Complete US10 for the responsive branded shell.
3. Complete US1 as the primary household budget MVP.
4. Validate US10 and US1 independently.
5. Add remaining P1 stories in priority order.
6. Add P2 stories, including profile management, and complete Polish.

### Incremental Delivery

1. Foundation ready.
2. Add US10 -> validate responsive brand and accessibility.
3. Add US1 -> validate budget workflow.
4. Add US2-US6 -> validate bills, income, accounts, and reports.
5. Add US7-US9 -> validate goals, zakat, and contributions.
6. Add US11 -> validate profile-photo and password flows.
7. Add synthetic SQL seed -> validate idempotency, cutover balances, and
   persisted dashboard history.
8. Add US12 -> validate reviewed salary updates and payslip privacy.
9. Add US13 and US14 -> validate usage and rental analytics without
   double-counting linked cash movements.

---

## Notes

- Tasks use exact file paths and stable IDs; supplemental T157-T161 preserve
  earlier identifiers and are listed with Phase 10.
- T152 remains historically complete for the manual production workflow and
  recovery checklist. T162-T169 add staging-specific preparation and approval
  gates without changing T152's completion state or renumbering prior work.
- [P] tasks are parallelizable across different files.
- Story labels are present only in user-story phases.
- Data-model constraints are cited with exact `Entity.field` references.
- Run relevant tests and checks before a task is considered complete.
