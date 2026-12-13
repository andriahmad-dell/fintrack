# Quickstart Validation

## Preconditions

- PHP and MySQL compatibility has been verified for local Laragon and the
  Hostinger plan.
- Local and production configuration are separate.
- The test runner and spreadsheet reader are compatible with the verified PHP
  version.
- A test user and isolated test database are available.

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

6. Import a CSV/Excel file.
   - Verify preset mappings are shown and require confirmation.
   - Verify invalid and duplicate rows are visible.
   - Verify cancellation or skip does not create partial records.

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

## Required Checks

- Unit tests for exact monetary arithmetic and rounding.
- Integration tests for budgets, bills, income, snapshots, reports, and goals.
- Contract tests for import preview and atomic approval.
- Authorization tests for every sensitive read and state-changing request.
- Responsive layout, keyboard-accessibility, touch-target, and profile-flow
  tests at representative phone and desktop viewports.
- Secure file tests for profile-photo type, size, metadata, storage, and removal.
- Regression tests for every defect fixed.
- Diff checks and test-suite result review before completion or deployment.
