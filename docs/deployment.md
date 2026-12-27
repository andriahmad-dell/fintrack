# Deployment and recovery

Production deployment is not currently claimed as ready. Hostinger PHP,
MySQL, extension, storage, SSH, backup, and restore capabilities are not
verified. Deployment credentials must remain in the protected GitHub
`fintrack-production` environment.

The prepared workflow is manual-only and dispatches to a protected environment.
It does not deploy automatically on push and contains no production host,
username, password, SSH key, or database credential.

Before a real deployment:

1. Verify the production PHP/MySQL versions and required extensions.
2. Run required checks and migration dry-run/review.
3. Confirm backup/restore and private storage behavior.
4. Obtain protected-environment approval.
5. Deploy only the intended branch/release.
6. Verify health and canonical data; preserve a rollback/recovery checkpoint.
