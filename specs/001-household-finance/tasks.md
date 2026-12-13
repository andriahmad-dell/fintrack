# Tasks: FinTrack Household Finance

**Input**: Design documents from `/specs/001-household-finance/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md,
contracts/http-contracts.md, quickstart.md

**Tests**: Required by the specification and constitution for financial,
authorization, validation, import, and security-sensitive behavior.

**Organization**: Tasks are grouped by user story to enable independent
implementation and testing.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel because it uses a different file and has no
  dependency on incomplete tasks.
- **[Story]**: Maps to a user story from spec.md.
- Every task includes an exact file path.

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Establish the PHP/MySQL project and verify compatibility gates.

- [ ] T001 Verify exact PHP, MySQL, extension, resource, and Hostinger plan
  compatibility and record results in `specs/001-household-finance/research.md`
- [ ] T002 Create the planned project structure in `src/`, `tests/`, and
  `public/` per `specs/001-household-finance/plan.md`
- [ ] T003 Initialize PHP project metadata and compatible test dependencies in
  `composer.json`
- [ ] T004 Add local, test, and production environment templates in
  `.env.example`, `.env.testing.example`, and `.env.production.example`
- [ ] T005 [P] Configure PHP linting and formatting in `composer.json`
- [ ] T006 [P] Configure test runner and coverage settings in `phpunit.xml`
- [ ] T007 [P] Add shared application bootstrap in `src/config/bootstrap.php`
- [ ] T008 [P] Add database configuration loader in
  `src/config/database.php`

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Shared security, persistence, and financial primitives required by
every user story.

**CRITICAL**: No user story work begins before this phase completes.

- [ ] T009 Create schema migration for ownership and shared record fields in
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
- [ ] T015 [P] Add security tests for invalid input and state-changing requests in
  `tests/security/SecurityMiddlewareTest.php`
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

## Phase 3: User Story 1 - Create a Monthly Household Budget (Priority: P1)

**Goal**: Create monthly budgets with planned line items and separate actual
values and variance.

**Independent Test**: Create a budget, add planned values, record actual values,
and verify the planned amount remains unchanged.

- [ ] T020 [P] [US1] Unit-test monthly budget planned/actual separation and
  variance in `tests/unit/finance/MonthlyBudgetTest.php`
- [ ] T021 [P] [US1] Contract-test `POST /budgets` and `PUT /budgets/{id}` in
  `tests/contract/BudgetContractTest.php`
- [ ] T022 [P] [US1] Integration-test budget creation and prior-month retention
  in `tests/integration/BudgetWorkflowTest.php`
- [ ] T023 [US1] Implement `MonthlyBudget` constraints from data-model.md:
  `MonthlyBudget.year_month`, `MonthlyBudget.line_items`, and
  `MonthlyBudget.actual_values` in `src/domain/finance/MonthlyBudget.php`
- [ ] T024 [US1] Implement budget creation/edit service in
  `src/domain/finance/BudgetService.php`
- [ ] T025 [US1] Implement budget controller routes from
  `contracts/http-contracts.md` in `src/http/controllers/BudgetController.php`
- [ ] T026 [US1] Add budget entry and variance views in
  `src/http/views/budgets.php`
- [ ] T027 [US1] Add budget persistence and owner-scoped queries in
  `src/persistence/BudgetRepository.php`

**Checkpoint**: User Story 1 is independently functional and testable.

---

## Phase 4: User Story 2 - Record and Settle a Bill (Priority: P1)

**Goal**: Record recurring or one-time bills and settle them in the payment
month without losing history.

**Independent Test**: Create a recurring bill, leave it unpaid, settle it in a
later month, and verify due/payment period separation.

- [ ] T028 [P] [US2] Unit-test bill status transitions and cross-month settlement
  in `tests/unit/finance/BillTest.php`
- [ ] T029 [P] [US2] Contract-test bill create, settle, and status endpoints in
  `tests/contract/BillContractTest.php`
- [ ] T030 [P] [US2] Integration-test overdue and later-month payment behavior
  in `tests/integration/BillWorkflowTest.php`
- [ ] T031 [US2] Implement `Bill` constraints from data-model.md:
  `Bill.status`, `Bill.recurrence`, `Bill.due_date`, `Bill.paid_date`,
  `Bill.actual_amount`, `Bill.payment_account_id`, `Bill.payment_method`, and
  `Bill.notes` in `src/domain/finance/Bill.php`
- [ ] T032 [US2] Implement bill lifecycle and settlement service in
  `src/domain/finance/BillService.php`
- [ ] T033 [US2] Implement bill controller routes in
  `src/http/controllers/BillController.php`
- [ ] T034 [US2] Add bill entry, status, and settlement views in
  `src/http/views/bills.php`
- [ ] T035 [US2] Add bill persistence and history-preserving status updates in
  `src/persistence/BillRepository.php`

**Checkpoint**: User Story 2 is independently functional and testable.

---

## Phase 5: User Story 3 - Enter Variable Salary Details (Priority: P1)

**Goal**: Record salary components and flag mismatches without altering values.

**Independent Test**: Enter variable components and take-home pay, then verify
the link and mismatch review.

- [ ] T036 [P] [US3] Unit-test salary component validation and mismatch detection
  in `tests/unit/finance/SalaryComponentTest.php`
- [ ] T037 [P] [US3] Contract-test salary and component endpoints in
  `tests/contract/SalaryContractTest.php`
- [ ] T038 [P] [US3] Integration-test variable salary and mismatch review in
  `tests/integration/SalaryWorkflowTest.php`
- [ ] T039 [US3] Implement `IncomeRecord` constraints from data-model.md:
  `IncomeRecord.income_type`, `IncomeRecord.source_id`,
  `IncomeRecord.amount`, `IncomeRecord.earning_period`,
  `IncomeRecord.received_date`, `IncomeRecord.fiscal_year`, and
  `IncomeRecord.fiscal_quarter` in `src/domain/finance/IncomeRecord.php`
- [ ] T040 [US3] Implement `SalaryComponent` constraints from data-model.md:
  `SalaryComponent.component_type`, `SalaryComponent.amount`, and
  `SalaryComponent.income_record_id` in
  `src/domain/finance/SalaryComponent.php`
- [ ] T041 [US3] Implement salary summary/component service and mismatch review
  in `src/domain/finance/SalaryService.php`
- [ ] T042 [US3] Implement salary controller routes in
  `src/http/controllers/SalaryController.php`
- [ ] T043 [US3] Add salary component entry and mismatch views in
  `src/http/views/salary.php`
- [ ] T044 [US3] Add salary and component persistence in
  `src/persistence/SalaryRepository.php`

**Checkpoint**: User Story 3 is independently functional and testable.

---

## Phase 6: User Story 4 - Record Other Income (Priority: P1)

**Goal**: Record rental and user-defined income with explicit period and received
date.

**Independent Test**: Add rental and custom income, then verify source, period,
and received date in reports.

- [ ] T045 [P] [US4] Unit-test user-defined income source validation in
  `tests/unit/finance/OtherIncomeTest.php`
- [ ] T046 [P] [US4] Contract-test other-income endpoints in
  `tests/contract/OtherIncomeContractTest.php`
- [ ] T047 [P] [US4] Integration-test earning-period versus received-date
  reporting in `tests/integration/OtherIncomeWorkflowTest.php`
- [ ] T048 [US4] Implement other-income source and period constraints from
  data-model.md: `IncomeRecord.source_id`, `IncomeRecord.source_name`,
  `IncomeRecord.earning_period`, and `IncomeRecord.received_date` in
  `src/domain/finance/OtherIncomeService.php`
- [ ] T049 [US4] Implement user-defined source management in
  `src/domain/finance/IncomeSourceService.php`
- [ ] T050 [US4] Implement other-income controller routes in
  `src/http/controllers/OtherIncomeController.php`
- [ ] T051 [US4] Add other-income entry and period-basis views in
  `src/http/views/other-income.php`

**Checkpoint**: User Story 4 is independently functional and testable.

---

## Phase 7: User Story 5 - Reconcile Accounts and Balance Snapshots (Priority: P1)

**Goal**: Reconcile account snapshots without double-counting transfers or card
payments.

**Independent Test**: Create accounts and snapshots, then verify exact
reconciliation and classification.

- [ ] T052 [P] [US5] Unit-test account type and transaction classification rules
  in `tests/unit/finance/AccountTransactionTest.php`
- [ ] T053 [P] [US5] Unit-test exact snapshot reconciliation in
  `tests/unit/finance/BalanceSnapshotTest.php`
- [ ] T054 [P] [US5] Contract-test account, snapshot, and transaction endpoints
  in `tests/contract/AccountContractTest.php`
- [ ] T055 [P] [US5] Integration-test transfer and card-payment double-count
  prevention in `tests/integration/AccountWorkflowTest.php`
- [ ] T056 [US5] Implement `Account` constraints from data-model.md:
  `Account.account_type`, `Account.opening_balance`, and
  `Account.opening_date` in `src/domain/finance/Account.php`
- [ ] T057 [US5] Implement `Transaction` constraints from data-model.md:
  `Transaction.transaction_type`, `Transaction.account_id`,
  `Transaction.counter_account_id`, and `Transaction.amount` in
  `src/domain/finance/Transaction.php`
- [ ] T058 [US5] Implement `BalanceSnapshot` constraints from data-model.md:
  `BalanceSnapshot.reported_balance`, `BalanceSnapshot.calculated_balance`,
  `BalanceSnapshot.difference`, and `BalanceSnapshot.review_status` in
  `src/domain/finance/BalanceSnapshot.php`
- [ ] T059 [US5] Implement account reconciliation and classification service in
  `src/domain/finance/AccountService.php`
- [ ] T060 [US5] Implement account controller routes in
  `src/http/controllers/AccountController.php`
- [ ] T061 [US5] Add account, snapshot, and reconciliation views in
  `src/http/views/accounts.php`

**Checkpoint**: User Story 5 is independently functional and testable.

---

## Phase 8: User Story 6 - Import CSV/Excel Records Safely (Priority: P1)

**Goal**: Map, preview, validate, duplicate-review, and atomically apply
CSV/Excel imports.

**Independent Test**: Import valid, invalid, and duplicate rows and verify only
approved rows are saved.

- [ ] T062 [P] [US6] Unit-test import validation and row-level warnings in
  `tests/unit/imports/ImportValidatorTest.php`
- [ ] T063 [P] [US6] Unit-test duplicate detection and source context in
  `tests/unit/imports/DuplicateDetectionTest.php`
- [ ] T064 [P] [US6] Contract-test upload, mapping, preview, and approval
  endpoints in `tests/contract/ImportContractTest.php`
- [ ] T065 [P] [US6] Integration-test atomic import approval and cancellation in
  `tests/integration/ImportWorkflowTest.php`
- [ ] T066 [US6] Implement `ImportBatch` constraints from data-model.md:
  `ImportBatch.status`, `ImportBatch.mapping`, `ImportBatch.preview`,
  `ImportBatch.approved_rows`, `ImportBatch.skipped_rows`, and
  `ImportBatch.source_context` in `src/domain/imports/ImportBatch.php`
- [ ] T067 [US6] Implement file parsing and preset mapping service in
  `src/domain/imports/ImportParser.php`
- [ ] T068 [US6] Implement import validation, duplicate review, and atomic
  approval service in `src/domain/imports/ImportService.php`
- [ ] T069 [US6] Implement import controller routes in
  `src/http/controllers/ImportController.php`
- [ ] T070 [US6] Add mapping, preview, warning, and duplicate-review views in
  `src/http/views/imports.php`
- [ ] T071 [US6] Add import batch persistence and atomic transaction in
  `src/persistence/ImportRepository.php`

**Checkpoint**: User Story 6 is independently functional and testable.

---

## Phase 9: User Story 7 - Review Dashboard and Reports (Priority: P1)

**Goal**: Review monthly, ranged, and annual reports with explicit date bases
and drill-down.

**Independent Test**: Create records across months and verify every report total
exposes a period basis and underlying records.

- [ ] T072 [P] [US7] Unit-test report period and date-basis selection in
  `tests/unit/reports/ReportPeriodTest.php`
- [ ] T073 [P] [US7] Unit-test report totals and planned-versus-actual separation
  in `tests/unit/reports/ReportTotalsTest.php`
- [ ] T074 [P] [US7] Contract-test report and drill-down endpoints in
  `tests/contract/ReportContractTest.php`
- [ ] T075 [P] [US7] Integration-test monthly, ranged, and annual report
  consistency in `tests/integration/ReportWorkflowTest.php`
- [ ] T076 [US7] Implement `ReportPeriod` constraints from data-model.md:
  `ReportPeriod.period_type`, `ReportPeriod.start_date`,
  `ReportPeriod.end_date`, and `ReportPeriod.date_basis` in
  `src/domain/reports/ReportPeriod.php`
- [ ] T077 [US7] Implement report aggregation and drill-down service in
  `src/domain/reports/ReportService.php`
- [ ] T078 [US7] Implement report controller routes in
  `src/http/controllers/ReportController.php`
- [ ] T079 [US7] Add dashboard, comparison, and annual report views in
  `src/http/views/reports.php`
- [ ] T080 [US7] Add report persistence queries and underlying-record links in
  `src/persistence/ReportRepository.php`

**Checkpoint**: User Story 7 is independently functional and testable.

---

## Phase 10: User Story 8 - Create and Track a Financial Goal (Priority: P2)

**Goal**: Create, edit, track, and archive goals without losing history.

**Independent Test**: Create a goal, add contributions, verify progress and
remaining amount, and archive it.

- [ ] T081 [P] [US8] Unit-test goal progress and archive lifecycle in
  `tests/unit/finance/GoalTest.php`
- [ ] T082 [P] [US8] Contract-test goal and contribution endpoints in
  `tests/contract/GoalContractTest.php`
- [ ] T083 [P] [US8] Integration-test goal progress and archive history in
  `tests/integration/GoalWorkflowTest.php`
- [ ] T084 [US8] Implement `Goal` constraints from data-model.md:
  `Goal.target_amount`, `Goal.target_date`, `Goal.status`, and
  `Goal.contributions` in `src/domain/finance/Goal.php`
- [ ] T085 [US8] Implement goal progress and archive service in
  `src/domain/finance/GoalService.php`
- [ ] T086 [US8] Implement goal controller routes in
  `src/http/controllers/GoalController.php`
- [ ] T087 [US8] Add goal entry, progress, and archive views in
  `src/http/views/goals.php`

**Checkpoint**: User Story 8 is independently functional and testable.

---

## Phase 11: User Story 9 - Configure and Review a Zakat Estimate (Priority: P2)

**Goal**: Generate configurable, non-authoritative estimates with visible
inputs, assumptions, formula, and prior payments.

**Independent Test**: Configure salary/rental/custom rates and verify the
estimate result and disclosure.

- [ ] T088 [P] [US9] Unit-test configurable salary, rental, and custom rates in
  `tests/unit/zakat/ZakatSettingsTest.php`
- [ ] T089 [P] [US9] Unit-test estimate formula and missing source/rate behavior
  in `tests/unit/zakat/ZakatEstimateTest.php`
- [ ] T090 [P] [US9] Contract-test zakat settings and estimate endpoints in
  `tests/contract/ZakatContractTest.php`
- [ ] T091 [P] [US9] Integration-test estimate disclosure and prior-payment
  application in `tests/integration/ZakatWorkflowTest.php`
- [ ] T092 [US9] Implement `ZakatEstimate` constraints from data-model.md:
  `ZakatEstimate.source_breakdown`, `ZakatEstimate.assumptions`,
  `ZakatEstimate.formula`, `ZakatEstimate.result`, and
  `ZakatEstimate.prior_payments_applied` in
  `src/domain/zakat/ZakatEstimate.php`
- [ ] T093 [US9] Implement configurable zakat settings and defaults in
  `src/domain/zakat/ZakatSettingsService.php`
- [ ] T094 [US9] Implement estimate calculation and disclosure service in
  `src/domain/zakat/ZakatEstimateService.php`
- [ ] T095 [US9] Implement zakat controller routes in
  `src/http/controllers/ZakatController.php`
- [ ] T096 [US9] Add settings and estimate review views in
  `src/http/views/zakat.php`

**Checkpoint**: User Story 9 is independently functional and testable.

---

## Phase 12: User Story 10 - Record a Contribution and Correct Records (Priority: P2)

**Goal**: Record actual giving separately from estimates and correct/delete
owned records consistently.

**Independent Test**: Record a contribution, verify paid/remaining values, then
correct and delete a record and verify report updates.

- [ ] T097 [P] [US10] Unit-test contribution categories and estimate separation
  in `tests/unit/finance/ContributionTest.php`
- [ ] T098 [P] [US10] Unit-test correction and deletion effects in
  `tests/unit/finance/RecordCorrectionTest.php`
- [ ] T099 [P] [US10] Contract-test contribution, correction, and deletion
  endpoints in `tests/contract/ContributionContractTest.php`
- [ ] T100 [P] [US10] Integration-test paid/remaining values and consistent
  report updates in `tests/integration/ContributionWorkflowTest.php`
- [ ] T101 [US10] Implement `Contribution` constraints from data-model.md:
  `Contribution.category`, `Contribution.amount`, `Contribution.date`,
  `Contribution.account_id`, `Contribution.payment_method`, and
  `Contribution.recipient` in `src/domain/finance/Contribution.php`
- [ ] T102 [US10] Implement contribution and estimate-reconciliation service in
  `src/domain/finance/ContributionService.php`
- [ ] T103 [US10] Implement correction/deletion audit service in
  `src/domain/finance/RecordCorrectionService.php`
- [ ] T104 [US10] Implement contribution and record controller routes in
  `src/http/controllers/ContributionController.php`
- [ ] T105 [US10] Add contribution entry and estimate-versus-paid views in
  `src/http/views/contributions.php`
- [ ] T106 [US10] Add contribution persistence and owner-scoped correction/
  deletion in `src/persistence/ContributionRepository.php`

**Checkpoint**: User Story 10 is independently functional and testable.

---

## Phase 13: Polish & Cross-Cutting Concerns

**Purpose**: Complete shared validation, documentation, and release readiness.

- [ ] T107 [P] Add cross-story exact-money and period regression tests in
  `tests/unit/finance/CrossStoryRegressionTest.php`
- [ ] T108 [P] Add end-to-end monthly review validation in
  `tests/integration/MonthlyReviewTest.php`
- [ ] T109 [P] Add privacy and routine-log review checks in
  `tests/security/PrivacyTest.php`
- [ ] T110 Add database migration rollback and data-preservation procedure in
  `src/persistence/migrations/rollback.md`
- [ ] T111 [P] Add setup and verified-environment documentation in
  `docs/setup.md`
- [ ] T112 [P] Add financial rule and rounding documentation in
  `docs/financial-rules.md`
- [ ] T113 Add GitHub-to-Hostinger deployment workflow in
  `.github/workflows/deploy.yml`
- [ ] T114 Add deployment observability and recovery checklist in
  `docs/deployment.md`
- [ ] T115 Run `specs/001-household-finance/quickstart.md` validation and record
  any unavailable checks in `specs/001-household-finance/validation.md`

---

## Dependencies & Execution Order

### Phase Dependencies

- Setup (Phase 1) has no dependencies.
- Foundational (Phase 2) depends on Setup and blocks every user story.
- User stories (Phases 3-12) depend on Foundational and may proceed in priority
  order or in parallel when staffed.
- Polish (Phase 13) depends on all selected user stories.

### User Story Dependencies

- US1: independent after Foundational.
- US2: independent; uses shared money and auth primitives.
- US3: independent; uses shared income and auth primitives.
- US4: independent; uses shared income and auth primitives.
- US5: independent; uses shared account and transaction primitives.
- US6: independent; uses shared validation and persistence primitives.
- US7: depends on saved records from the stories being reported, but its
  implementation can proceed after Foundational.
- US8: independent after Foundational.
- US9: uses income records from US3/US4 and contributions from US10.
- US10: independent after Foundational; integrates with US9 estimate display.

### Parallel Opportunities

- Setup tasks T005-T008 may run in parallel.
- Foundational test tasks T011, T013, T015, T017, and T019 may run in parallel
  after their corresponding implementation dependencies.
- Within each story, test tasks marked [P] may run in parallel.
- Different user stories may run in parallel after Foundational.

---

## Parallel Example: User Story 6

```text
T062 Unit-test import validation
T063 Unit-test duplicate detection
T064 Contract-test import endpoints
T065 Integration-test atomic approval
```

These tasks use different test files and can run together before implementation.

---

## Implementation Strategy

### MVP First

1. Complete Setup and Foundational.
2. Complete US1 as the MVP.
3. Validate US1 independently.
4. Add US2-US7 in priority order.
5. Add US8-US10 and complete Polish.

### Incremental Delivery

1. Foundation ready.
2. Add US1 -> validate budget workflow.
3. Add US2 -> validate bill workflow.
4. Add US3-US4 -> validate income workflows.
5. Add US5-US6 -> validate reconciliation and safe migration.
6. Add US7 -> validate reporting.
7. Add US8-US10 -> validate goals, zakat, and contributions.

---

## Notes

- Tasks use exact file paths and sequential task IDs.
- [P] tasks are parallelizable across different files.
- Story labels are present only in user-story phases.
- Data-model constraints are cited with exact `Entity.field` references.
- Run relevant tests and checks before a task is considered complete.
