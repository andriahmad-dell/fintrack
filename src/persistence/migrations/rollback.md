# Migration rollback and data preservation

FinTrack migrations are additive and must preserve canonical financial history.
Before applying a migration:

1. Record the migration filename, checksum, database name, operator, and time.
2. Export only the schema and synthetic/test data needed for recovery.
3. Confirm backups and recovery reachability outside the application.
4. Use a staging/test database before production.

Rollback is data-preserving: do not drop tables or rewrite financial values.
For an applied migration, reverse only a newly added, empty, and unused object;
otherwise retain the object and stop, then document the required data migration.
Never roll back 001/003/005/006/011/016 independently when dependent data
exists. Profile photos, original payslips, and private storage references are
retained unless an owner explicitly requests deletion and cleanup succeeds.

Production rollback is unavailable until Hostinger PHP/MySQL compatibility,
backup/restore support, and protected environment gates are verified.
