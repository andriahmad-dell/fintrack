# External private seed and cutover preparation

This document describes an external process only. The application does not
contain a workbook importer or seed SQL loader.

## Canonical mappings

Map source workbooks into existing canonical tables only: users, accounts,
transactions, income records, salary components, bills, budgets, snapshots,
goals, rentals, contributions, estimates, consumption, and profile records.
Every record requires the selected owner and canonical date/category/amount.

## Stable duplicate protection

Use source-derived stable keys and payload fingerprints. Re-running identical
data must not duplicate canonical rows or alter balances. Existing keys with
conflicting payloads must be reported, never silently replaced.

## Cutover

Specify an explicit cutoff date and confirmed end-of-day reference balance for
every mapped account. Opening balances anchor at that cutoff. Posted ledger
transactions strictly after cutoff contribute to the application-computed
balance. Historical activity at/before cutoff must not be applied twice.

## Reconciliation

Report each account's cutoff, reference balance, computed balance, difference,
prior snapshot anchors, underdetermined intervals, unresolved source rows,
ambiguous transfers, missing mappings, and duplicates. A matching balance is
not proof that source history is complete.

## Privacy

Real workbooks, source SQL, reconciliation reports, passwords, private photo
data, and production credentials must remain outside Git, fixtures, CI logs,
and web-accessible paths.
