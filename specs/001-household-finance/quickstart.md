# Quickstart Validation

## Preconditions

- PHP and MySQL compatibility has been verified for local Laragon and the
  Hostinger plan.
- Local and production configuration are separate.
- The test runner is compatible with the verified PHP version.
- A test user and isolated test database are available.
- All seed and cutover checks use synthetic data only. Do not load real
  workbooks, real SQL payloads, or real reconciliation reports into Git,
  fixtures, CI logs, or web-accessible paths.

## Validation Scenarios

1. Create a monthly budget with planned IDR values and categories.
   - Verify planned and actual values remain separate.
   - Verify variance changes without overwriting planned values.

2. Create and settle a bill in a later month.
   - Verify due month and payment month remain distinct.
   - Verify unpaid/overdue status and later-month payment reporting.

3. Enter variable salary components and take-home pay.
   - Verify component records remain linked to the summary.
   - Verify mismatches are flagged without changing either value.

4. Add rental and custom income.
   - Verify source, earning period, and received date remain visible.

5. Reconcile account snapshots.
   - Verify exact differences are shown.
   - Verify transfers and card payments are not double counted.

6. Verify historical seed persistence and dashboard behavior using synthetic
   fixtures.
   - Verify seeded canonical records display without source files or an app
     importer.
   - Verify plans, forecasts, subtotals, and snapshots are not counted as cash
     flow and cutover activity is not counted twice.

7. Review reports.
   - Verify every total exposes its date basis and drill-down records.
   - Verify planned and actual values are distinct.

8. Create a goal and add contributions.
   - Verify target, progress, remaining amount, and archive behavior.

9. Configure and review a zakat estimate.
   - Verify 2.5% salary and 5% rental defaults are configurable.
   - Verify custom other-income percentage is accepted.
   - Verify inputs, assumptions, formula, period, and non-authoritative label.

10. Record a contribution and correct/delete a record.
    - Verify paid and remaining values remain separate from estimates.
    - Verify reports update consistently after correction or deletion.

11. Run authorization checks.
    - Verify a test user cannot read or change another user's records.

12. Validate responsive branded layouts.
    - Verify representative phone and desktop viewport tests have no horizontal
      page scrolling or inaccessible controls.
    - Verify touch targets, focus states, labels, and error feedback.
    - Verify the FinTrack logo remains readable and accessible at both sizes.

13. Change and remove a profile photo.
    - Verify valid files are accepted and invalid/unsafe files are rejected.
    - Verify the current photo remains unchanged after rejection.
    - Verify removal uses a safe fallback and no private URL is exposed.

14. Change a password.
    - Verify current-password re-authentication and confirmation are required.
    - Verify invalid inputs preserve the existing password.
    - Verify password values never appear in errors or logs.

15. Manage multiple bank accounts and digital wallets.
    - Verify multiple account records can be created and reviewed.
    - Verify only masked identifiers are shown and stored.
    - Verify passwords, PINs, and full payment credentials are rejected.

16. Validate SQL seed idempotency and account cutover with synthetic fixtures
    in a local MySQL database.
    - For each seeded account, show historical snapshot intervals calculated
      from prior confirmed balances, plus cutoff date, confirmed reference
      balance, application-computed balance, difference, and unresolved rows.
    - An account without a prior confirmed balance anchor is reported as
      underdetermined; no balancing amount is fabricated.
    - Run the same seed twice and verify no duplicate rows or balance changes.
    - Apply the first post-cutover transaction and verify the calculated balance
      changes exactly once.
    - Include ambiguous transfers, duplicate entries, missing dates/account
      mappings, and unexplained differences as flagged test cases; verify no
      balancing entries are fabricated.
    - Verify a matching balance does not claim that history is complete.
    - Verify seeded rows belong to the selected owner and are denied to another
      user.

17. Enter salary manually and review an uploaded payslip PDF/image.
    - Verify varying layouts and line items show source text, confidence,
      unknown fields, and user-correctable values.
    - Verify no extracted salary is saved before explicit review and approval.
    - Verify original-document retention is optional and no third-party
      transmission occurs without an explicit provider/privacy decision.

18. Review consumption analytics.
    - Verify electricity, water, phone/mobile, internet, household costs, and
      vehicle fuel/maintenance are categorized and filterable.
    - Verify usage quantities are optional, units are shown, and only compatible
      units are compared.
    - Verify a consumption record linked to a bill/transaction is counted once.

19. Manage the house and apartment rentals.
    - Verify tenants/leases, due/paid/outstanding rent, deposits, vacancy, and
      operating costs are visible by property and period.
    - Verify refundable deposits are not rental income and net cash flow uses
      actual received rent less unique linked costs.
    - Verify rental records and linked general income/expenses are not counted
      twice and cross-user access is denied.

## Required Checks

- Unit tests for exact monetary arithmetic and rounding.
- Integration tests for budgets, bills, income, snapshots, reports, and goals.
- Synthetic seed-to-dashboard and seed/cutover checks; no application import
  endpoints or importer tests exist.
- Authorization tests for every sensitive read and state-changing request.
- Responsive layout, keyboard-accessibility, touch-target, and profile-flow
  tests at representative phone and desktop viewports.
- Secure file tests for profile-photo type, size, metadata, storage, and removal.
- Synthetic local-MySQL seed tests for idempotent reruns, per-account cutover
  reconciliation, initial dashboard calculations, owner isolation, and the
  first post-cutover transaction.
- Payslip tests for changing layouts, line items, confidence/unknown fields,
  correction/approval, optional retention, and third-party privacy boundaries.
- Consumption tests for categories, optional usage, compatible-unit comparison,
  and expense single-counting.
- Rental tests for leases, rent lifecycle, deposits, vacancy, costs, net cash
  flow, authorization, and single-count linked movements.
- Responsive phone/desktop and accessibility tests for dashboard and normal
  post-cutover entry, payslip review, consumption entry and analytics, and
  separate house/apartment rental tracking.
- Regression tests for every defect fixed.
- Diff checks and test-suite result review before completion or deployment.
