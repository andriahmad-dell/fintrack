# Quickstart Validation

## Preconditions

- Local PHP 8.3.36, the `pdo_mysql` extension, and a read-only connection to
  the MySQL 8.4.3 `fintrackdev` schema are verified. The connection probe does
  not prove that the T009 migration was applied and does not replace synthetic
  migration, seed-idempotency, or cutover checks.
- Hostinger preflight reported MariaDB 12.3.4 and an empty production schema;
  production was not accessed during this validation. Verify schema and
  migration compatibility on staging. Hostinger's PHP web runtime and plan
  capabilities remain unverified; do not deploy or choose Hostinger-specific
  dependencies until confirmed.
- Keep FinTrack in `C:\fintrack`. Use a loopback-only PHP built-in server on a
  non-80 port; do not change Laragon's shared Apache settings, JEDA, or its
  database.
- Local and production configuration are separate.
- Profile photos require PHP's `fileinfo`, GD, and `zlib` extensions and a configured
  private `FINTRACK_PROFILE_PHOTO_DIRECTORY` outside the web root. On Windows,
  verify its ACL restricts access to the application identity before setting
  `FINTRACK_PROFILE_PHOTO_ACL_VERIFIED=1`. Keep PHP upload limits at least
  5 MiB and the POST limit larger than the upload limit. Set a finite PHP
  `memory_limit`; image dimensions are checked against processing capacity.
  Photos are re-encoded and may be compressed to fit private storage.
- The initial password for an existing user is provisioned interactively with
  `scripts\provision-profile.ps1`; the command refuses to overwrite an existing
  hash. Never pass a password as a command argument or configuration value.
- PHPUnit 11.5 is selected as a development-only test runner and is compatible
  with local PHP 8.3.36. Hostinger PHP compatibility remains unverified; do not
  rely on this dependency in production until that runtime is confirmed.
- Composer 2.10.3 is available through
  `C:\laragon\bin\composer\composer.phar`; the Composer command is not on PATH.
- Confirm the isolated local FinTrack test database before running synthetic
  fixtures; do not access or modify JEDA's database.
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
   - Create a monthly, quarterly, or yearly series; explicitly approve an
     occurrence using its expected due date and verify retries do not duplicate
     that occurrence.
   - Change, pause, and inactivate a series; verify existing occurrences remain
     unchanged, editing next_due_date preserves the original anchor day, and
     only active series can create future occurrences.
   - Settle with a same-owner account and verify one linked expense transaction
     is counted in the payment month; reject cross-owner accounts and duplicate
     settlements without changing prior data.

3. Enter variable salary components and take-home pay.
   - Verify component records remain linked to the summary.
   - Verify the signed sum of supplied non-take-home components is compared
     with the summary amount and mismatches are flagged without changing either
     value.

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

8. Create a goal and add dated progress entries with IDR amounts.
   - Verify target, progress, remaining amount, and archive behavior.
   - Link an entry to an existing same-owner transaction and verify the link
     creates no additional cash movement.

9. Configure and review a zakat estimate.
   - Verify 2.5% salary and 5% rental defaults are configurable.
   - Verify custom other-income percentage is accepted.
   - Verify inputs, assumptions, formula, period, and non-authoritative label.

10. Record a contribution and correct/delete a record.
    - Verify paid and remaining values remain separate from estimates.
    - Verify reports update consistently after correction or deletion.

11. Run authorization checks.
    - Use two synthetic users and verify the intended user's seeded canonical
      records are readable, but the other user cannot read or modify them
      through application routes, reports, or drill-downs.
    - Verify an own-record positive control succeeds and a denied write leaves
      the other user's data unchanged.
12. Validate responsive branded layouts.
    - At 375x812 and 1366x768 CSS pixels, test the dashboard and normal
      post-cutover entry, payslip review, consumption entry and analytics, and
      separate house/apartment rental tracking.
    - For each viewport, report pass/total and pass rate; meet the 95%
      responsive-layout thresholds in SC-013 and SC-026, with no horizontal
      page scrolling or inaccessible controls. Count individual task/control
      checks rather than one aggregate result per workflow.
    - Keep SC-014 keyboard and accessibility assertions distinct from the
      responsive-layout pass rate.
    - Verify touch targets, focus states, labels, and error feedback.
    - Verify the FinTrack logo remains readable and accessible at both sizes.

13. Change and remove a profile photo.
    - Verify JPEG, PNG, and WebP files up to 5 MiB are accepted and invalid,
      unsupported, oversized, or unsafe files are rejected.
    - Verify the current photo remains unchanged after rejection.
    - Verify removal uses a safe fallback and no private URL is exposed.

14. Change a password.
    - Verify current-password re-authentication and confirmation are required,
      the minimum length is 12 characters, and no composition rule is imposed.
    - Verify invalid inputs preserve the existing password.
    - Verify a successful change invalidates every session, including the
      current session.
    - Verify password values never appear in errors or logs.

15. Manage multiple bank accounts and digital wallets.
    - Verify multiple account records can be created and reviewed.
    - Verify only a non-identifying label or masked suffix is accepted and
      stored; the full identifier is never requested or stored.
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
    - Verify a second synthetic user cannot read or change another user's
      payslip draft, an own-record positive control succeeds, and denied writes
      leave the draft unchanged.

18. Review consumption analytics.
    - Verify electricity, water, phone/mobile, internet, household costs, and
      vehicle fuel/maintenance are categorized and filterable.
    - Verify usage quantities are optional, units are shown, and only compatible
      units are compared.
    - Verify a consumption record linked to a bill/transaction is counted once.
    - Verify the other synthetic user's records are denied for reads and writes
      and excluded from analytics; an own-record positive control succeeds and
      denied writes leave data unchanged.

19. Manage the house and apartment rentals.
    - Verify tenants/leases, due/paid/outstanding rent, deposits, vacancy, and
      operating costs are visible by property and period.
    - Verify refundable deposits are not rental income and net cash flow uses
      actual received rent less unique linked costs.
    - Verify rental records and linked general income/expenses are not counted
      twice; cross-user reads/writes are denied, own-record access succeeds,
      and denied writes leave data unchanged.
    - Verify vacancy periods have inclusive dates, permit an open end, reject
      an end before the start and overlap with an active lease, and remain
      separate from rent-received records.
    - Verify tenant records contain only an optional non-identifying alias;
      clearing it preserves non-identifying lease and financial history.

## Required Checks

- Unit tests for exact monetary arithmetic and rounding.
- Integration tests for budgets, bills, income, snapshots, reports, and goals;
  record elapsed time for a representative monthly review of income, bills,
  budgets, accounts, goals, and giving and pass only at 10 minutes or less.
- Synthetic seed-to-dashboard and seed/cutover checks; no application import
  endpoints or importer tests exist.
- Authorization tests for every sensitive read and state-changing request,
  including two-user seeded-record route/report/drill-down checks, own-record
  positive controls, and denied writes that leave data unchanged.
- Responsive layout tests at 375x812 and 1366x768 CSS pixels for all four
  named workflows, with pass/total and pass rate reported per viewport against
  the 95% SC-013/SC-026 thresholds. Keep keyboard/accessibility assertions
  separate under SC-014.
- Secure file tests for JPEG/PNG/WebP profile-photo type, 5 MiB size limit,
  metadata, storage, and removal.
- Synthetic local-MySQL seed tests for idempotent reruns, per-account cutover
  reconciliation, initial dashboard calculations, owner isolation, and the
  first post-cutover transaction.
- Payslip tests for changing layouts, line items, confidence/unknown fields,
  correction/approval, optional retention, third-party privacy boundaries, and
  cross-user draft denial.
- Consumption tests for categories, optional usage, compatible-unit comparison,
  expense single-counting, cross-user read/write denial, analytics exclusion,
  own-record positive control, and unchanged data after denied writes.
- Rental tests for leases, rent lifecycle, deposits, vacancy, costs, net cash
  flow, inclusive/open vacancy dates and overlap rejection, alias removal,
  authorization, and single-count linked movements.
- Responsive phone/desktop and accessibility tests for dashboard and normal
  post-cutover entry, payslip review, consumption entry and analytics, and
  separate house/apartment rental tracking.
- Regression tests for every defect fixed.
- Diff checks and test-suite result review before completion or deployment.
