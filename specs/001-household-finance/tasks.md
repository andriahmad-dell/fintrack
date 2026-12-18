# Tasks: FinTrack Household Finance

**Input**: Design documents from `/specs/001-household-finance/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md,
contracts/http-contracts.md, quickstart.md

**Tests**: Required by the specification and constitution for financial,
authorization, validation, import, responsive layout, accessibility, profile
security, and secure-file behavior.

**Organization**: Tasks are grouped by user story to enable independent
implementation and testing.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel because it uses a different file and has no
  dependency on incomplete tasks.
- **[Story]**: Maps to a user story from spec.md.
- Every task includes an exact file path.

## Phase 1: Setup (Shared Infrastructure)

- [ ] T001 Verify exact PHP, MySQL, extension, resource, and Hostinger
  compatibility and record results in
  `specs/001-household-finance/research.md`
- [ ] T002 Create the planned project structure in `src/`, `public/`, and
  `tests/` per `specs/001-household-finance/plan.md`
- [ ] T003 Initialize PHP project metadata and compatible test dependencies in
  `composer.json`
- [ ] T004 Add local, test, and production environment templates in
  `.env.example`, `.env.testing.example`, and `.env.production.example`
- [ ] T005 [P] Configure PHP linting and formatting in `composer.json`
- [ ] T006 [P] Configure test runner and coverage settings in `phpunit.xml`
- [ ] T007 [P] Add shared application bootstrap in `src/config/bootstrap.php`
- [ ] T008 [P] Add database configuration loader in `src/config/database.php`

---

## Phase 2: Foundational (Blocking Prerequisites)

**CRITICAL**: No user story work begins before this phase completes.

- [ ] T009 Create schema migration for `owner_id` ownership constraints on
  `MonthlyBudget.owner_id`, `Bill.owner_id`, `IncomeRecord.owner_id`,
  `SalaryComponent.owner_id`, `Account.owner_id`, `UserProfile.owner_id`,
  `ProfilePhoto.owner_id`, `Transaction.owner_id`,
  `BalanceSnapshot.owner_id`, `ImportBatch.owner_id`,
  `PayslipReview.owner_id`, `ConsumptionRecord.owner_id`,
  `RentalProperty.owner_id`, `RentalTenant.owner_id`, `RentalLease.owner_id`,
  `RentalCharge.owner_id`, `RentalDeposit.owner_id`, `RentalCost.owner_id`,
  `ZakatEstimate.owner_id`, `Contribution.owner_id`, `Goal.owner_id`, and
  `ReportPeriod.owner_id` from `data-model.md` in
  `src/persistence/migrations/001_initial_schema.sql`
- [ ] T010 Implement exact decimal money value and IDR rounding rules in
  `src/domain/finance/Money.php`
- [ ] T011 [P] Unit-test exact money arithmetic and rounding boundaries in
  `tests/unit/finance/MoneyTest.php`
- [ ] T012 Implement authenticated-user session and ownership middleware in
  `src/http/middleware/AuthMiddleware.php`
- [ ] T013 [P] Add authorization tests for cross-user reads and writes in
  `tests/security/AuthorizationTest.php`
- [ ] T014 Implement request validation, CSRF protection, and safe error mapping
  in `src/http/middleware/SecurityMiddleware.php`
- [ ] T015 [P] Add security tests for invalid input and state-changing requests
  in `tests/security/SecurityMiddlewareTest.php`
- [ ] T016 Implement safe database access and transaction wrapper in
  `src/persistence/Database.php`
- [ ] T017 [P] Implement private-data-safe logging and error handling in
  `src/support/ErrorHandler.php`
- [ ] T018 Implement shared HTTP routing and response helpers in
  `src/http/Router.php`
- [ ] T019 [P] Add contract tests for common authentication and error behavior
  in `tests/contract/CommonContractTest.php`

**Checkpoint**: Foundation ready; user story phases may proceed independently.

---

## Phase 3: User Story 11 - Polished Responsive Branded Interface (Priority: P1)

**Goal**: Provide a consistent branded phone/desktop interface with touch-friendly
controls, keyboard access, and a FinTrack logo.

**Independent Test**: Run representative entry/review flows at phone and desktop
viewports and verify layout, touch targets, focus, labels, and branding.

- [ ] T020 [P] [US11] Record the approved CSS/JavaScript approach or unresolved
  blocker in `specs/001-household-finance/research.md`
- [ ] T021 [P] [US11] Add responsive-layout tests for phone and desktop viewports
  in `tests/integration/ResponsiveLayoutTest.php`
- [ ] T022 [P] [US11] Add keyboard, focus, label, and error-accessibility tests
  in `tests/security/AccessibilityTest.php`
- [ ] T023 [P] [US11] Add logo and brand-consistency contract tests in
  `tests/contract/BrandContractTest.php`
- [ ] T024 [US11] Implement responsive branded styles in
  `public/assets/css/app.css`
- [ ] T025 [US11] Implement responsive navigation and interaction behavior in
  `public/assets/js/app.js`
- [ ] T026 [US11] Add the approved FinTrack logo asset in
  `public/assets/images/logo.svg`
- [ ] T027 [US11] Add branded server-rendered layout and navigation in
  `src/http/views/layout.php`
- [ ] T028 [US11] Add responsive UI integration coverage in
  `tests/integration/ResponsiveUiTest.php`

**Checkpoint**: User Story 11 is independently functional and testable.

---

## Phase 4: User Story 1 - Create a Monthly Household Budget (Priority: P1)

**Goal**: Create monthly budgets with planned line items and separate actual
values and variance.

**Independent Test**: Create a budget, add planned values, record actual values,
and verify the planned amount remains unchanged.

- [ ] T029 [P] [US1] Unit-test budget planned/actual separation and variance in
  `tests/unit/finance/MonthlyBudgetTest.php`
- [ ] T030 [P] [US1] Contract-test `POST /budgets` and `PUT /budgets/{id}` in
  `tests/contract/BudgetContractTest.php`
- [ ] T031 [P] [US1] Integration-test budget creation and prior-month retention
  in `tests/integration/BudgetWorkflowTest.php`
- [ ] T032 [US1] Implement `MonthlyBudget` constraints from data-model.md:
  `MonthlyBudget.year_month`, `MonthlyBudget.status`,
  `MonthlyBudget.line_items`, and
  `MonthlyBudget.actual_values` in `src/domain/finance/MonthlyBudget.php`
- [ ] T033 [US1] Implement budget creation/edit service in
  `src/domain/finance/BudgetService.php`
- [ ] T034 [US1] Implement budget controller routes in
  `src/http/controllers/BudgetController.php`
- [ ] T035 [US1] Add budget entry and variance views in
  `src/http/views/budgets.php`
- [ ] T036 [US1] Add budget persistence and owner-scoped queries in
  `src/persistence/BudgetRepository.php`

**Checkpoint**: User Story 1 is independently functional and testable.

---

## Phase 5: User Story 2 - Record and Settle a Bill (Priority: P1)

**Goal**: Record recurring or one-time bills and settle them in the payment
month without losing history.

**Independent Test**: Create a recurring bill, leave it unpaid, settle it in a
later month, and verify due/payment period separation.

- [ ] T037 [P] [US2] Unit-test bill status transitions and cross-month settlement
  in `tests/unit/finance/BillTest.php`
- [ ] T038 [P] [US2] Contract-test bill create, settle, and status endpoints in
  `tests/contract/BillContractTest.php`
- [ ] T039 [P] [US2] Integration-test overdue and later-month payment behavior
  in `tests/integration/BillWorkflowTest.php`
- [ ] T040 [US2] Implement `Bill` constraints from data-model.md:
  `Bill.name`, `Bill.category`, `Bill.status`, `Bill.recurrence`,
  `Bill.due_date`, `Bill.paid_date`,
  `Bill.actual_amount`, `Bill.payment_account_id`, `Bill.payment_method`,
  and `Bill.notes` in `src/domain/finance/Bill.php`
- [ ] T041 [US2] Implement bill lifecycle and settlement service in
  `src/domain/finance/BillService.php`
- [ ] T042 [US2] Implement bill controller routes in
  `src/http/controllers/BillController.php`
- [ ] T043 [US2] Add bill entry, status, and settlement views in
  `src/http/views/bills.php`
- [ ] T044 [US2] Add bill persistence and history-preserving status updates in
  `src/persistence/BillRepository.php`

**Checkpoint**: User Story 2 is independently functional and testable.

---

## Phase 6: User Story 3 - Enter Variable Salary Details (Priority: P1)

**Goal**: Record salary components and flag mismatches without altering values.

**Independent Test**: Enter variable components and take-home pay, then verify
the link and mismatch review.

- [ ] T045 [P] [US3] Unit-test salary component validation and mismatch detection
  in `tests/unit/finance/SalaryComponentTest.php`
- [ ] T046 [P] [US3] Contract-test salary and component endpoints in
  `tests/contract/SalaryContractTest.php`
- [ ] T047 [P] [US3] Integration-test variable salary and mismatch review in
  `tests/integration/SalaryWorkflowTest.php`
- [ ] T048 [US3] Implement `IncomeRecord` constraints from data-model.md:
  `IncomeRecord.income_type`, `IncomeRecord.source_id`,
  `IncomeRecord.amount`, `IncomeRecord.earning_period`,
  `IncomeRecord.received_date`, `IncomeRecord.source_name`,
  `IncomeRecord.notes`, `IncomeRecord.fiscal_year`, and
  `IncomeRecord.fiscal_quarter` in `src/domain/finance/IncomeRecord.php`
- [ ] T049 [US3] Implement `SalaryComponent` constraints from data-model.md:
  `SalaryComponent.component_type`, `SalaryComponent.amount`,
  `SalaryComponent.income_record_id`, and `SalaryComponent.notes` in
  `src/domain/finance/SalaryComponent.php`
- [ ] T050 [US3] Implement salary summary/component service and mismatch review
  in `src/domain/finance/SalaryService.php`
- [ ] T051 [US3] Implement salary controller routes in
  `src/http/controllers/SalaryController.php`
- [ ] T052 [US3] Add salary component entry and mismatch views in
  `src/http/views/salary.php`
- [ ] T053 [US3] Add salary and component persistence in
  `src/persistence/SalaryRepository.php`

**Checkpoint**: User Story 3 is independently functional and testable.

---

## Phase 7: User Story 4 - Record Other Income (Priority: P1)

**Goal**: Record rental and user-defined income with explicit period and
received date.

**Independent Test**: Add rental and custom income, then verify source, period,
and received date in reports.

- [ ] T054 [P] [US4] Unit-test user-defined income source validation in
  `tests/unit/finance/OtherIncomeTest.php`
- [ ] T055 [P] [US4] Contract-test other-income endpoints in
  `tests/contract/OtherIncomeContractTest.php`
- [ ] T056 [P] [US4] Integration-test earning-period versus received-date
  reporting in `tests/integration/OtherIncomeWorkflowTest.php`
- [ ] T057 [US4] Implement other-income source and period constraints from
  data-model.md: `IncomeRecord.source_id`, `IncomeRecord.source_name`,
  `IncomeRecord.earning_period`, and `IncomeRecord.received_date` in
  `src/domain/finance/OtherIncomeService.php`
- [ ] T058 [US4] Implement user-defined source management in
  `src/domain/finance/IncomeSourceService.php`
- [ ] T059 [US4] Implement other-income controller routes in
  `src/http/controllers/OtherIncomeController.php`
- [ ] T060 [US4] Add other-income entry and period-basis views in
  `src/http/views/other-income.php`

**Checkpoint**: User Story 4 is independently functional and testable.

---

## Phase 8: User Story 5 - Reconcile Accounts and Balance Snapshots (Priority: P1)

**Goal**: Manage multiple bank/cash/card/digital-wallet accounts, reconcile
snapshots, and prevent double counting.

**Independent Test**: Create multiple accounts and snapshots, verify exact
reconciliation, masked identifiers, and classification.

- [ ] T061 [P] [US5] Unit-test account types and transaction classification rules
  in `tests/unit/finance/AccountTransactionTest.php`
- [ ] T062 [P] [US5] Unit-test exact snapshot reconciliation in
  `tests/unit/finance/BalanceSnapshotTest.php`
- [ ] T063 [P] [US5] Contract-test account, snapshot, and transaction endpoints
  in `tests/contract/AccountContractTest.php`
- [ ] T064 [P] [US5] Integration-test transfer and card-payment double-count
  prevention in `tests/integration/AccountWorkflowTest.php`
- [ ] T065 [P] [US5] Add secure identifier and credential-rejection tests in
  `tests/security/AccountSecurityTest.php`
- [ ] T066 [US5] Implement `Account` constraints from data-model.md:
  `Account.name`, `Account.account_type`, `Account.provider`,
  `Account.identifier_masked`,
  `Account.opening_balance`, `Account.opening_date`, and `Account.status` in
  `src/domain/finance/Account.php`
- [ ] T067 [US5] Implement `Transaction` constraints from data-model.md:
  `Transaction.transaction_type`, `Transaction.account_id`,
  `Transaction.counter_account_id`, `Transaction.amount`, `Transaction.date`,
  `Transaction.category`, `Transaction.source_name`, and
  `Transaction.notes` in
  `src/domain/finance/Transaction.php`
- [ ] T068 [US5] Implement `BalanceSnapshot` constraints from data-model.md:
  `BalanceSnapshot.account_id`, `BalanceSnapshot.snapshot_date`,
  `BalanceSnapshot.reported_balance`, `BalanceSnapshot.calculated_balance`,
  `BalanceSnapshot.difference`, and `BalanceSnapshot.review_status` in
  `src/domain/finance/BalanceSnapshot.php`
- [ ] T069 [US5] Implement account reconciliation and classification service in
  `src/domain/finance/AccountService.php`
- [ ] T070 [US5] Implement account controller routes in
  `src/http/controllers/AccountController.php`
- [ ] T071 [US5] Add responsive account, wallet, snapshot, and reconciliation
  views in `src/http/views/accounts.php`

**Checkpoint**: User Story 5 is independently functional and testable.

---

## Phase 9: User Story 6 - Import CSV/Excel Records Safely (Priority: P1)

**Goal**: Map, preview, validate, duplicate-review, and atomically apply
CSV/Excel imports.

**Independent Test**: Import valid, invalid, and duplicate rows and verify only
approved rows are saved.

- [ ] T072 [P] [US6] Unit-test import validation and row-level warnings in
  `tests/unit/imports/ImportValidatorTest.php`
- [ ] T073 [P] [US6] Unit-test duplicate detection and source context in
  `tests/unit/imports/DuplicateDetectionTest.php`
- [ ] T074 [P] [US6] Contract-test upload, mapping, preview, and approval
  endpoints in `tests/contract/ImportContractTest.php`
- [ ] T075 [P] [US6] Integration-test atomic import approval and cancellation in
  `tests/integration/ImportWorkflowTest.php`
- [ ] T076 [US6] Implement `ImportBatch` constraints from data-model.md:
  `ImportBatch.file_name`, `ImportBatch.file_hash`, `ImportBatch.status`,
  `ImportBatch.mapping`, `ImportBatch.preview`, `ImportBatch.approved_rows`,
  `ImportBatch.skipped_rows`, and `ImportBatch.source_context` in
  `src/domain/imports/ImportBatch.php`
- [ ] T077 [US6] Implement file parsing and preset mapping service in
  `src/domain/imports/ImportParser.php`
- [ ] T078 [US6] Implement import validation, duplicate review, and atomic
  approval service in `src/domain/imports/ImportService.php`
- [ ] T079 [US6] Implement import controller routes in
  `src/http/controllers/ImportController.php`
- [ ] T080 [US6] Add mapping, preview, warning, and duplicate-review views in
  `src/http/views/imports.php`
- [ ] T081 [US6] Add import batch persistence and atomic transaction in
  `src/persistence/ImportRepository.php`

**Checkpoint**: User Story 6 is independently functional and testable.

---

## Phase 10: User Story 7 - Review Dashboard and Reports (Priority: P1)

**Goal**: Review monthly, ranged, and annual reports with explicit date bases
and drill-down.

**Independent Test**: Create records across months and verify every report total
exposes a period basis and underlying records.

- [ ] T082 [P] [US7] Unit-test report period and date-basis selection in
  `tests/unit/reports/ReportPeriodTest.php`
- [ ] T083 [P] [US7] Unit-test report totals and planned-versus-actual separation
  in `tests/unit/reports/ReportTotalsTest.php`
- [ ] T084 [P] [US7] Contract-test report and drill-down endpoints in
  `tests/contract/ReportContractTest.php`
- [ ] T085 [P] [US7] Integration-test monthly, ranged, and annual report
  consistency in `tests/integration/ReportWorkflowTest.php`
- [ ] T086 [US7] Implement `ReportPeriod` constraints from data-model.md:
  `ReportPeriod.period_type`, `ReportPeriod.start_date`,
  `ReportPeriod.end_date`, and `ReportPeriod.date_basis` in
  `src/domain/reports/ReportPeriod.php`
- [ ] T087 [US7] Implement report aggregation and drill-down service in
  `src/domain/reports/ReportService.php`
- [ ] T088 [US7] Implement report controller routes in
  `src/http/controllers/ReportController.php`
- [ ] T089 [US7] Add responsive dashboard, comparison, and annual report views
  in `src/http/views/reports.php`
- [ ] T090 [US7] Add report persistence queries and underlying-record links in
  `src/persistence/ReportRepository.php`
- [ ] T091 [US7] Add report accessibility and mobile-readability tests in
  `tests/integration/ReportResponsiveTest.php`

**Checkpoint**: User Story 7 is independently functional and testable.

---

## Phase 11: User Story 8 - Create and Track a Financial Goal (Priority: P2)

**Goal**: Create, edit, track, and archive goals without losing history.

**Independent Test**: Create a goal, add contributions, verify progress and
remaining amount, and archive it.

- [ ] T092 [P] [US8] Unit-test goal progress and archive lifecycle in
  `tests/unit/finance/GoalTest.php`
- [ ] T093 [P] [US8] Contract-test goal and contribution endpoints in
  `tests/contract/GoalContractTest.php`
- [ ] T094 [P] [US8] Integration-test goal progress and archive history in
  `tests/integration/GoalWorkflowTest.php`
- [ ] T095 [US8] Implement `Goal` constraints from data-model.md:
  `Goal.name`, `Goal.target_amount`, `Goal.target_date`, `Goal.status`, and
  `Goal.contributions` in `src/domain/finance/Goal.php`
- [ ] T096 [US8] Implement goal progress and archive service in
  `src/domain/finance/GoalService.php`
- [ ] T097 [US8] Implement goal controller routes in
  `src/http/controllers/GoalController.php`
- [ ] T098 [US8] Add responsive goal entry, progress, and archive views in
  `src/http/views/goals.php`

**Checkpoint**: User Story 8 is independently functional and testable.

---

## Phase 12: User Story 9 - Configure and Review a Zakat Estimate (Priority: P2)

**Goal**: Generate configurable, non-authoritative estimates with visible
inputs, assumptions, formula, and prior payments.

**Independent Test**: Configure salary/rental/custom rates and verify the
estimate result and disclosure.

- [ ] T099 [P] [US9] Unit-test configurable salary, rental, and custom rates in
  `tests/unit/zakat/ZakatSettingsTest.php`
- [ ] T100 [P] [US9] Unit-test estimate formula and missing source/rate behavior
  in `tests/unit/zakat/ZakatEstimateTest.php`
- [ ] T101 [P] [US9] Contract-test zakat settings and estimate endpoints in
  `tests/contract/ZakatContractTest.php`
- [ ] T102 [P] [US9] Integration-test estimate disclosure and prior-payment
  application in `tests/integration/ZakatWorkflowTest.php`
- [ ] T103 [US9] Implement `ZakatEstimate` constraints from data-model.md:
  `ZakatEstimate.period`, `ZakatEstimate.source_breakdown`,
  `ZakatEstimate.assumptions`, `ZakatEstimate.formula`,
  `ZakatEstimate.result`, `ZakatEstimate.status`, and
  `ZakatEstimate.prior_payments_applied` in
  `src/domain/zakat/ZakatEstimate.php`
- [ ] T104 [US9] Implement configurable zakat settings and defaults in
  `src/domain/zakat/ZakatSettingsService.php`
- [ ] T105 [US9] Implement estimate calculation and disclosure service in
  `src/domain/zakat/ZakatEstimateService.php`
- [ ] T106 [US9] Implement zakat controller routes and responsive views in
  `src/http/controllers/ZakatController.php` and
  `src/http/views/zakat.php`

**Checkpoint**: User Story 9 is independently functional and testable.

---

## Phase 13: User Story 10 - Record a Contribution and Correct Records (Priority: P2)

**Goal**: Record actual giving separately from estimates and correct/delete
owned records consistently.

**Independent Test**: Record a contribution, verify paid/remaining values, then
correct and delete a record and verify report updates.

- [ ] T107 [P] [US10] Unit-test contribution categories and estimate separation
  in `tests/unit/finance/ContributionTest.php`
- [ ] T108 [P] [US10] Unit-test correction and deletion effects in
  `tests/unit/finance/RecordCorrectionTest.php`
- [ ] T109 [P] [US10] Contract-test contribution, correction, and deletion
  endpoints in `tests/contract/ContributionContractTest.php`
- [ ] T110 [P] [US10] Integration-test paid/remaining values and consistent
  report updates in `tests/integration/ContributionWorkflowTest.php`
- [ ] T111 [US10] Implement `Contribution` constraints from data-model.md:
  `Contribution.category`, `Contribution.amount`, `Contribution.date`,
  `Contribution.account_id`, `Contribution.payment_method`, and
  `Contribution.recipient`, and `Contribution.notes` in
  `src/domain/finance/Contribution.php`
- [ ] T112 [US10] Implement contribution and estimate-reconciliation service in
  `src/domain/finance/ContributionService.php`
- [ ] T113 [US10] Implement correction/deletion audit service in
  `src/domain/finance/RecordCorrectionService.php`
- [ ] T114 [US10] Implement contribution and record controller routes in
  `src/http/controllers/ContributionController.php`
- [ ] T115 [US10] Add contribution entry and estimate-versus-paid views in
  `src/http/views/contributions.php`
- [ ] T116 [US10] Add contribution persistence and owner-scoped correction/
  deletion in `src/persistence/ContributionRepository.php`

**Checkpoint**: User Story 10 is independently functional and testable.

---

## Phase 14: User Story 12 - Secure User Profile Management (Priority: P2)

**Goal**: Change/remove a profile photo and change a password through secure,
authenticated, validated flows.

**Independent Test**: Change/remove a photo and change a password with valid
and invalid inputs, verifying authorization and secure file handling.

- [ ] T117 [P] [US12] Unit-test profile-photo validation and removal behavior
  in `tests/unit/profile/ProfilePhotoTest.php`
- [ ] T118 [P] [US12] Unit-test password-change validation and re-authentication
  in `tests/unit/profile/PasswordChangeTest.php`
- [ ] T119 [P] [US12] Contract-test profile, photo, and password endpoints in
  `tests/contract/ProfileContractTest.php`
- [ ] T120 [P] [US12] Integration-test secure photo/password workflows and
  cross-user denial in `tests/integration/ProfileWorkflowTest.php`
- [ ] T121 [US12] Implement `UserProfile` constraints from data-model.md:
  `UserProfile.display_name`, `UserProfile.photo_reference`,
  `UserProfile.photo_status`, `UserProfile.password_hash`, and
  `UserProfile.password_updated_at` in `src/domain/profile/UserProfile.php`
- [ ] T122 [US12] Implement `ProfilePhoto` constraints from data-model.md:
  `ProfilePhoto.storage_key`, `ProfilePhoto.mime_type`,
  `ProfilePhoto.size_bytes`, `ProfilePhoto.checksum`, and
  `ProfilePhoto.status` in `src/domain/profile/ProfilePhoto.php`
- [ ] T123 [US12] Implement profile-photo validation, storage, replacement,
  and removal service in `src/domain/profile/ProfileService.php`
- [ ] T124 [US12] Implement password re-authentication and approved policy
  change service in `src/domain/profile/PasswordService.php`
- [ ] T125 [US12] Implement profile controller routes in
  `src/http/controllers/ProfileController.php`
- [ ] T126 [US12] Add responsive profile photo/password views in
  `src/http/views/profile.php`

**Checkpoint**: User Story 12 is independently functional and testable.

---

## Phase 15: User Story 13 - Bootstrap Historical Excel Finance (Priority: P1)

**Goal**: Import one-time historical workbooks into persistent financial
records with mapping, reconciliation, duplicate protection, and an initial
dashboard based only on approved saved history.

**Independent Test**: Preview a workbook, map monthly plan/actual expenses,
salary, balances, dates, and notes, reconcile totals, decide duplicates, approve
atomically, then verify saved history and dashboard totals.

- [ ] T127 [US13] Inspect the supplied workbooks and record actual sheets,
  columns, date/formula conventions, and reconciliation rules in
  `specs/001-household-finance/research.md`; do not infer missing layouts
- [ ] T128 [P] [US13] Unit-test historical workbook mapping and row validation
  in `tests/unit/imports/HistoricalBootstrapMappingTest.php`
- [ ] T129 [P] [US13] Unit-test period/type reconciliation and accepted
  differences in `tests/unit/imports/HistoricalReconciliationTest.php`
- [ ] T130 [P] [US13] Unit-test file and row duplicate fingerprints, including
  renamed files, in `tests/unit/imports/HistoricalDuplicateTest.php`
- [ ] T131 [P] [US13] Contract-test historical mapping, reconciliation, preview,
  and approval in `tests/contract/HistoricalBootstrapContractTest.php`
- [ ] T132 [P] [US13] Integration-test atomic approval, cancellation, retry,
  dashboard seeding, no partial writes, and cross-user access denial in
  `tests/integration/HistoricalBootstrapWorkflowTest.php`
- [ ] T133 [US13] Extend `ImportBatch` using `data-model.md` fields
  `ImportBatch.import_purpose`, `ImportBatch.period_coverage`,
  `ImportBatch.reconciliation`, and `ImportBatch.approval_timestamp` in
  `src/domain/imports/ImportBatch.php` and
  `src/persistence/migrations/002_historical_bootstrap.sql`
- [ ] T134 [US13] Implement workbook sheet/column mapping and row parsing for
  the confirmed source layouts in `src/domain/imports/HistoricalWorkbookParser.php`
- [ ] T135 [US13] Implement source/target reconciliation and file/row duplicate
  review in `src/domain/imports/HistoricalBootstrapService.php`
- [ ] T136 [US13] Implement atomic approval and provenance persistence in
  `src/persistence/HistoricalImportRepository.php`
- [ ] T137 [US13] Add owner-scoped historical bootstrap routes in
  `src/http/controllers/HistoricalImportController.php`
- [ ] T138 [US13] Add mapping, reconciliation, duplicate-decision, and approval
  screens in `src/http/views/historical-import.php`
- [ ] T139 [US13] Integrate approved historical records into the initial
  dashboard without counting plans or snapshots as cash movement in
  `src/domain/reports/ReportService.php` and
  `tests/integration/HistoricalDashboardTest.php`

**Checkpoint**: Historical bootstrap is independently testable and the initial
dashboard reflects saved, reconciled history.

---

## Phase 16: User Story 14 - Review Payslip Salary Updates (Priority: P1)

**Goal**: Support manual salary entry and future PDF/image payslip extraction,
with confidence/unknown-field review, user correction/approval, optional
original retention, and no unapproved third-party transmission.

**Independent Test**: Submit changing payslip layouts and line items, review
source text and confidence flags, correct and approve values, then verify only
approved salary records persist and retention/privacy choices are respected.

- [ ] T140 [US14] Resolve supported PDF/image formats, extraction engine,
  confidence-review threshold, provider/privacy decision, and original
  retention policy in `specs/001-household-finance/research.md`; prohibit
  third-party transmission absent explicit approval
- [ ] T141 [P] [US14] Unit-test extraction provenance, variable layouts,
  line-item mapping, low-confidence, and unknown-field behavior in
  `tests/unit/payslips/PayslipExtractionTest.php`
- [ ] T142 [P] [US14] Security-test authorization, private temporary storage,
  optional retention, and no external transmission without an explicit
  provider decision in `tests/security/PayslipPrivacyTest.php`
- [ ] T143 [P] [US14] Contract-test upload, review/correction, approval, and
  original deletion in `tests/contract/PayslipReviewContractTest.php`
- [ ] T144 [P] [US14] Integration-test manual salary compatibility, no-save
  before approval, corrected component persistence, and cleanup in
  `tests/integration/PayslipReviewWorkflowTest.php`
- [ ] T145 [US14] Implement `PayslipReview` using `data-model.md` fields
  `PayslipReview.file_name`, `PayslipReview.file_hash`,
  `PayslipReview.source_retention_choice`, `PayslipReview.extraction_status`,
  `PayslipReview.extracted_fields`, `PayslipReview.line_items`,
  `PayslipReview.reviewed_fields`, `PayslipReview.confidence_by_field`,
  `PayslipReview.unknown_fields`, `PayslipReview.corrections`,
  `PayslipReview.approval_status`, `PayslipReview.source_text_reference`,
  `PayslipReview.created_at`, `PayslipReview.approved_at`, and
  `PayslipReview.retention_expires_at` in
  `src/domain/payslips/PayslipReview.php` and
  `src/persistence/migrations/003_payslip_review.sql`
- [ ] T146 [US14] Implement extraction behind the approved privacy/provider
  boundary and preserve source text and field confidence in
  `src/domain/payslips/PayslipExtractionService.php`
- [ ] T147 [US14] Implement user correction, explicit approval, and creation of
  salary/component records only after approval in
  `src/domain/payslips/PayslipReviewService.php`
- [ ] T148 [US14] Implement private temporary-file validation and user-selected
  original retention/deletion in `src/domain/payslips/PayslipFileService.php`
- [ ] T149 [US14] Add owner-scoped payslip upload, review, approval, and source
  deletion routes in `src/http/controllers/PayslipController.php`
- [ ] T150 [US14] Add manual/payslip choice, extraction review, confidence and
  unknown-field correction, approval, and retention controls in
  `src/http/views/payslip-review.php`

**Checkpoint**: Payslip-derived salary is saved only after user review and
approval; original-file retention and provider use honor explicit decisions.

---

## Phase 17: User Story 15 - Analyze Household Consumption (Priority: P2)

**Goal**: Record and compare electricity, water, phone/mobile, internet,
household, and vehicle fuel/maintenance costs with optional compatible usage
units and single-count expenses.

**Independent Test**: Enter supported categories with and without usage units,
compare periods, and verify linked bills/transactions count only once.

- [ ] T151 [P] [US15] Unit-test category validation, optional quantities, and
  compatible-unit comparison in `tests/unit/consumption/ConsumptionRecordTest.php`
- [ ] T152 [P] [US15] Integration-test linked bill/transaction single-counting,
  period reports, and cross-user access denial in
  `tests/integration/ConsumptionWorkflowTest.php`
- [ ] T153 [P] [US15] Contract-test consumption create, edit, and report
  endpoints in `tests/contract/ConsumptionContractTest.php`
- [ ] T154 [US15] Implement `ConsumptionRecord` using `data-model.md` fields
  `ConsumptionRecord.category`, `ConsumptionRecord.date`,
  `ConsumptionRecord.period`, `ConsumptionRecord.amount`,
  `ConsumptionRecord.quantity`, `ConsumptionRecord.unit`,
  `ConsumptionRecord.transaction_id`, `ConsumptionRecord.bill_id`,
  `ConsumptionRecord.source_name`, and `ConsumptionRecord.notes` in
  `src/domain/consumption/ConsumptionRecord.php` and
  `src/persistence/migrations/004_consumption.sql`
- [ ] T155 [US15] Implement supported category, unit compatibility, and
  consumption aggregation rules in
  `src/domain/consumption/ConsumptionService.php`
- [ ] T156 [US15] Add owner-scoped consumption routes in
  `src/http/controllers/ConsumptionController.php`
- [ ] T157 [US15] Add responsive consumption entry, category summaries,
  period comparisons, and usage views in
  `src/http/views/consumption.php` and
  `src/domain/reports/ConsumptionReportService.php`

**Checkpoint**: Consumption spending and compatible usage comparisons are
available without double-counting linked cash movements.

---

## Phase 18: User Story 16 - Manage House and Apartment Rentals (Priority: P1)

**Goal**: Manage the house and apartment independently, including tenant/lease
history, rent due/paid, deposits, vacancy, operating costs, and net cash flow.

**Independent Test**: Record leases, due/paid/partial rent, vacancy, refundable
deposits, and operating costs, then verify per-property and combined cash flow,
authorization, and single-count linked movements.

- [ ] T158 [P] [US16] Unit-test lease periods, partial/late rent, vacancy,
  deposit liabilities, and cost-date behavior in
  `tests/unit/rentals/RentalLifecycleTest.php`
- [ ] T159 [P] [US16] Unit-test per-property net cash flow and linked
  income/expense single-counting in
  `tests/unit/rentals/RentalCashFlowTest.php`
- [ ] T160 [P] [US16] Contract-test property, lease, charge, deposit, cost,
  and report routes in `tests/contract/RentalContractTest.php`
- [ ] T161 [P] [US16] Integration-test house/apartment separation, authorized
  access, rent lifecycle, deposits, costs, and reports in
  `tests/integration/RentalWorkflowTest.php`
- [ ] T162 [US16] Implement `RentalProperty.property_type`,
  `RentalProperty.name`, `RentalProperty.occupancy_status`,
  `RentalProperty.notes`, `RentalTenant.display_name`,
  `RentalTenant.contact_reference`, `RentalTenant.notes`,
  `RentalLease.property_id`, `RentalLease.tenant_id`,
  `RentalLease.start_date`, `RentalLease.end_date`,
  `RentalLease.rent_amount`, `RentalLease.payment_frequency`,
  `RentalLease.status`, and `RentalLease.notes` using `data-model.md` in
  `src/domain/rentals/RentalProperty.php`,
  `src/domain/rentals/RentalTenant.php`,
  `src/domain/rentals/RentalLease.php`, and
  `src/persistence/migrations/005_rentals.sql`
- [ ] T163 [US16] Implement `RentalCharge.due_date`,
  `RentalCharge.property_id`, `RentalCharge.lease_id`,
  `RentalCharge.amount_due`, `RentalCharge.paid_amount`,
  `RentalCharge.paid_date`, `RentalCharge.status`,
  `RentalCharge.income_record_id`, `RentalCharge.transaction_id`,
  `RentalDeposit.property_id`, `RentalDeposit.lease_id`,
  `RentalDeposit.amount`, `RentalDeposit.received_date`,
  `RentalDeposit.refunded_amount`, `RentalDeposit.refunded_date`,
  `RentalDeposit.status`, `RentalDeposit.transaction_id`,
  `RentalDeposit.notes`, `RentalCost.property_id`, `RentalCost.category`,
  `RentalCost.amount`, `RentalCost.incurred_date`, `RentalCost.paid_date`,
  `RentalCost.transaction_id`, `RentalCost.bill_id`, and `RentalCost.notes`
  using `data-model.md`
  in `src/domain/rentals/RentalCharge.php`,
  `src/domain/rentals/RentalDeposit.php`, and
  `src/domain/rentals/RentalCost.php`
- [ ] T164 [US16] Implement due/paid/outstanding rent, occupancy, deposit, and
  unique-cost/net-cash-flow rules in `src/domain/rentals/RentalService.php`
- [ ] T165 [US16] Add owner-scoped property, tenant, lease, rent, deposit, cost,
  and report routes in `src/http/controllers/RentalController.php`
- [ ] T166 [US16] Add responsive per-property rental dashboards and forms for
  tenant/lease, rent, deposit, vacancy, and costs in
  `src/http/views/rentals.php`

**Checkpoint**: Each property has a separate rental history and net cash flow;
linked cash movements and refundable deposits are classified correctly.

---

## Phase 19: Polish & Cross-Cutting Concerns

- [ ] T167 [P] Add cross-story exact-money and period regression tests in
  `tests/unit/finance/CrossStoryRegressionTest.php`
- [ ] T168 [P] Add end-to-end monthly review validation in
  `tests/integration/MonthlyReviewTest.php`
- [ ] T169 [P] Add privacy and routine-log review checks in
  `tests/security/PrivacyTest.php`
- [ ] T170 [P] Add responsive-layout and accessibility regression tests for
  historical import, payslip review, consumption, and rental workflows at phone
  and desktop viewports in
  `tests/security/ResponsiveAccessibilityRegressionTest.php`
- [ ] T171 [P] Add secure profile-photo and password regression tests in
  `tests/security/ProfileSecurityRegressionTest.php`
- [ ] T172 Add database migration rollback and data-preservation procedure in
  `src/persistence/migrations/rollback.md`
- [ ] T173 [P] Add setup and verified-environment documentation in
  `docs/setup.md`
- [ ] T174 [P] Add financial rule and rounding documentation in
  `docs/financial-rules.md`
- [ ] T175 Add GitHub-to-Hostinger deployment workflow and recovery checklist in
  `.github/workflows/deploy.yml` and `docs/deployment.md`
- [ ] T176 Run `specs/001-household-finance/quickstart.md` validation and record
  unavailable checks in `specs/001-household-finance/validation.md`

---

## Dependencies & Execution Order

### Phase Dependencies

- Setup (Phase 1) has no dependencies.
- Foundational (Phase 2) depends on Setup and blocks every user story.
- User stories (Phases 3-18) depend on Foundational and may proceed in priority
  order or in parallel when staffed.
- Polish (Phase 19) depends on all selected user stories.

### User Story Dependencies

- US11: independent after Foundational; provides shared responsive shell.
- US1-US7: independent after Foundational, except reports consume saved records.
- US8: independent after Foundational.
- US9: uses income records from US3/US4 and contributions from US10.
- US10: independent after Foundational; integrates with US9.
- US12: independent after Foundational; uses shared authentication primitives.
- US13: extends US6 import infrastructure and integrates with US7 dashboard
  aggregation; workbook-specific parser finalization waits for source workbook
  inspection.
- US14: uses US3 salary/component records; extraction implementation waits for
  the documented OCR and privacy/provider decision.
- US15: uses shared transaction/bill links and integrates with US7 reports;
  incompatible units are not compared.
- US16: uses shared account/income/expense reporting concepts and integrates
  with US7; rental records remain separately addressable by property.

### Parallel Opportunities

- Setup tasks T005-T008 may run in parallel.
- Foundational test tasks T011, T013, T015, T017, and T019 may run in parallel
  after their implementation dependencies.
- Within each story, test tasks marked [P] may run in parallel.
- Different user stories may run in parallel after Foundational.

---

## Parallel Example: User Story 12

```text
T117 Unit-test profile-photo validation
T118 Unit-test password-change validation
T119 Contract-test profile endpoints
T120 Integration-test profile security
```

These tasks use different test files and can run together before implementation.

## Parallel Example: User Stories 13-16

```text
US13 workbook mapping, reconciliation, and duplicate-detection unit tests
US14 payslip extraction and privacy-boundary tests
US15 consumption unit and single-count tests
US16 rental lifecycle and net-cash-flow tests
```

These test tasks use separate files and can be prepared in parallel after the
relevant source-layout and privacy decisions are recorded.

---

## Implementation Strategy

### MVP First

1. Complete Setup and Foundational.
2. Complete US11 for the responsive branded shell.
3. Complete US1 as the primary household budget MVP.
4. Validate US11 and US1 independently.
5. Add remaining P1 stories in priority order.
6. Add P2 stories, including profile management, and complete Polish.

### Incremental Delivery

1. Foundation ready.
2. Add US11 -> validate responsive brand and accessibility.
3. Add US1 -> validate budget workflow.
4. Add US2-US7 -> validate bills, income, accounts, imports, and reports.
5. Add US8-US10 -> validate goals, zakat, and contributions.
6. Add US12 -> validate profile-photo and password flows.
7. Add US13 -> establish historical data and validate dashboard totals.
8. Add US14 -> validate reviewed salary updates and payslip privacy.
9. Add US15 and US16 -> validate usage and rental analytics without
   double-counting linked cash movements.

---

## Notes

- Tasks use exact file paths and sequential task IDs.
- [P] tasks are parallelizable across different files.
- Story labels are present only in user-story phases.
- Data-model constraints are cited with exact `Entity.field` references.
- Run relevant tests and checks before a task is considered complete.
