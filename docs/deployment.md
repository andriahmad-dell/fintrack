# Deployment and recovery

## Hostinger staging: manual split-root release

This runbook describes local preparation and future approval-gated staging
actions. It does not authorize SSH, upload, cutover, a hosted probe, or database
import. Repository-root auto-deploy remains off. The prepared
`.github/workflows/deploy.yml` is a manual production placeholder, not a
staging deploy mechanism.

Hostinger repository-root deployment was reported to place the full checkout
inside the web root. Do not repeat that layout. For the staging package:

- Public document root: `public_html/fintrack/`. Allowlist only `index.php`,
  `assets/css/app.css`, and `assets/js/app.js`.
- Private release: the sibling tree
  `fintrack-staging-private/releases/e546b93f/` containing `src/`, `vendor/`,
  `composer.json`, and the unchanged `composer.lock`.
- Private storage: use explicit absolute paths outside the entire
  `public_html` tree. Keep secrets, `.git`, archives, backups, database dumps,
  and uploaded files out of every public root.
- The entry point resolves the public root from `__DIR__` and the release from
  `dirname(__DIR__, 2)`. The package is based on `e546b93f` plus recorded local
  changes; it is not a pristine build of that commit.

The Windows split-root rehearsal used a no-connection database stub. A separate
local MariaDB package rehearsal is not evidence of Hostinger PHP behavior,
hosting permissions, or the SQL mode on a hosted import connection.

### Hosted configuration (operator-reported)

The staging web runtime is PHP 8.3 under LiteSpeed. LiteSpeed does not apply
`.user.ini`; the active staging `public_html/fintrack/.htaccess` supplies
`php_value auto_prepend_file "<absolute private env.php path>"` inside
`<IfModule LiteSpeed>`. It also denies web access to `.user.ini` with a
`<Files ".user.ini">` rule. `.user.ini` is retained only as an inactive
fallback. Preserve both T165 `.htaccess` blocks in any future release or
rollback.
The operator-reported T165 request verified PHP 8.3.38, the required
extensions, environment injection, private release access, and storage
isolation; sanitized output is recorded in
`specs/001-household-finance/validation.md`. This runtime verification does
not by itself establish application readiness. Migration import, first-user
provisioning, and the staging application checks are recorded separately in
`specs/001-household-finance/validation.md`.

The operator reports that Cloudflare proxies the staging domain; the
Hostinger CDN is active but unused because Cloudflare is in front. The active
`public_html/fintrack/.htaccess` also contains this staging no-store block,
after the Basic Auth lines and before `<IfModule mod_rewrite.c>`:

```apache
# BEGIN fintrack-staging-no-store
# Staging is behind Basic Auth: forbid browser/CDN caching so gated files are never served from a shared cache.
<IfModule mod_expires.c>
ExpiresActive Off
</IfModule>
<IfModule mod_headers.c>
Header unset Expires
Header set Cache-Control "private, no-store, max-age=0"
Header set CDN-Cache-Control "no-store"
</IfModule>
# END fintrack-staging-no-store
```

Keep this staging protection, or configure Cloudflare to bypass cache for the
staging hostname. Production must never place authenticated or private
responses in a shared cache; decide separately whether ungated static assets
may be cached.

The private configuration design is:

- `fintrack-staging-private/config/.env.staging` is mode `0600` and contains
  `KEY=VALUE` settings. It supplies `APP_ENV=staging`, the database connection
  settings for `127.0.0.1:3306` and the staging schema, explicit profile and
  payslip storage paths under `fintrack-staging-private/storage/`, and
  `FINTRACK_PAYSLIP_UPLOADS_ENABLED=0`. Do not copy secret values into this
  runbook or deployment evidence.
- `fintrack-staging-private/config/env.php` is mode `0600`, emits no output,
  and calls `putenv()` for each configured key. The web prepend and CLI
  prepend both load this private loader.
- SSH CLI commands must use
  `/opt/alt/php83/usr/bin/php -d auto_prepend_file=<absolute private env.php path>`.
  The default SSH `php` is PHP 8.1 and must not be used for this release.
- The database password was changed before settings were configured. The
  database user is limited to the staging schema. T165 did not connect to the
  database or apply migrations.
- The private root is mode `0711`; its `config`, `holding`, `incoming`,
  `releases`, and `storage` directories and backup files are mode `0700`/`0600`.
  The operator reports that the web process owner matches, so reducing the
  private root to `0700` is a follow-up.

### Pre-cutover backup gate

**Status: BACKUP VERIFIED; RESTORE NOT REHEARSED.** User-provided Hostinger SSH
evidence reports `fintrack.tar: OK` for
`~/domains/andritechenthusiast.com/fintrack-backups/pre-cutover-20261228T141710Z-N0Uxrj/fintrack.tar`.
A subsequent read-only `tar -df` comparison reportedly found no differences
for archived entries. This evidence was supplied by the user and was not
independently rechecked in this local pass. The restore has not been rehearsed,
and this is not evidence of a database backup or restore.

Before any staging file change, obtain separate approval and confirm that the
verified archive covers the current FinTrack public tree, private
release/configuration, and private storage that must be preserved. Record the
source paths, timestamp, file inventory, and SHA-256 checksums in a private
operator record outside `public_html`; verify the copy is readable and that
the intended restore paths are unambiguous. Do not include credentials in the
record.

If the backup cannot be verified, stop before cutover. Do not overwrite or
remove the current release or recovery copy.

### Static HTTPS challenge and limits

A static challenge may use a harmless test page such as the previously reported
`staging-check.html`, but only after approval and without bypassing the existing
password gate. Record the requested HTTPS URL, timestamp, status, and whether
the existing Basic Auth prompt was required. Remove the challenge page after
its separately approved test.

A successful HTTPS/static-page response establishes only TLS and static-file
delivery for that URL at that time. It does not verify PHP, front-controller
routing, private sibling readability, database access, authenticated app
routes, or upload/storage behavior. No new test page or hosted request was
performed for this runbook update.

Operator-provided screenshots show the staging subdomain's
`/staging-check.html` prompting for sign-in and then displaying the static
page. On the apex domain, `/fintrack/` and
`/fintrack/staging-check.html` displayed a Hostinger parked page. These
screenshots do not establish numeric statuses or response headers and apply
only to those static URLs; hPanel's password-protection listing and the
existing Basic Auth configuration do not prove protection of a new PHP file.
Earlier operator-reported hPanel PHP Info showed PHP 8.3.38 via CGI/FastCGI,
the required extensions, PDO `mysql`, and GD JPEG/PNG/WebP support. Those
settings were context only; the later T165 HTTPS probe identified the
effective staging SAPI as LiteSpeed and separately verified the runtime.

### Routing, authentication, and cutover

Before cutover, review the proposed `/login` front-controller rewrite with the
Hostinger-managed Basic Auth rules already protecting the staging directory.
Confirm direct requests for `assets/css/app.css` and `assets/js/app.js` remain
static-file requests, while non-file application paths reach `index.php`.
Do not replace, move, weaken, or recreate the existing parent
`public_html/.htaccess`, `.htpasswd`, or Hostinger-managed authentication
settings. The general prohibition on diagnostic routes and public PHP
information pages remains in force, subject only to the narrowly scoped,
separately approved T165 procedure below.

File cutover requires a verified backup, local package and Linux checks,
separate approval, and verified hosted PHP/runtime/private-path prerequisites.
Change only `public_html/fintrack/` and the selected private release under
`fintrack-staging-private/`. Preserve the password gate, main site, `jeda`, and
all unrelated hosting files. After cutover, verify both sides of the gate:
unauthenticated requests remain blocked, and an authenticated browser can load
`/login`, complete the approved sign-in flow, reach a protected route, and load
the allowlisted assets. Confirm private paths cannot be fetched over HTTP and
that no private files appear in the public tree.

Stop and do not broaden the change if the password gate, rewrite behavior,
authenticated flow, assets, or private-file isolation differs from the
approved expectation. Roll back only the FinTrack staging public files and
release from the verified copy; do not change parent auth files or unrelated
sites. Preserve evidence and request review before retrying. File rollback
does not roll back or authorize database changes.

### T165-only temporary PHP probe

The general ban above remains in force: do not add a persistent or generally
available diagnostic route, public PHP information page, or `phpinfo()` output.
The only possible exception is a unique, temporary, direct PHP file used once
by the operator for T165, and only after separate explicit approval for that
hosted check. This runbook amendment does not itself authorize SSH, file
creation, a hosted request, or any other hosting action.

No currently documented Hostinger-supported method that avoids a new endpoint
has been shown to verify all T165 requirements from the effective staging web
runtime. hPanel PHP Info and the existing static HTTPS challenge are context
only: neither verifies PHP execution at the staging path, environment
injection, private sibling access, or configured storage isolation. If
Hostinger policy or security guidance prohibits even this temporary protected
probe, preserve that prohibition: do not create it. T165 then requires a
Hostinger-supported alternative that verifies the same criteria without a new
endpoint, or explicit provider clarification that this tightly limited probe
is permitted. Do not infer permission from SSH access, hPanel settings, or
static Basic Auth evidence.

Before creating anything, the operator must have separate approval for the
one-time T165 probe and confirm that current Hostinger/provider policy permits
it. The pre-cutover backup gate above also applies to this temporary staging
file change; stop if its coverage and recovery paths are not confirmed. The
intended staging target is
`https://fintrack.andritechenthusiast.com/`; Hostinger support identified its
document root as
`/home/u952857351/domains/andritechenthusiast.com/public_html/fintrack`.
Confirm that the active web-vhost mapping and effective PHP `DOCUMENT_ROOT`
match this exact target and directory. Do not guess or test alternate targets
as substitutes. The apex route
`https://andritechenthusiast.com/fintrack/` is a known possible route to the
same public tree, but prior parked-page screenshots do not establish its
numeric status, mapping, or behavior for a new PHP file. Identify every
confirmed hostname, alias, rewrite, or route that could expose the same
physical file from the verified mapping. Test the marker at each such route
before proceeding to diagnostics. If any mapping or response is ambiguous,
including an unclassified parked/rewrite response, stop without enabling
diagnostics.

The approved procedure, if all prerequisites are met, must use exactly one
unique, non-overwriting filename directly under the confirmed staging
document root. First create only a harmless PHP marker that emits a fixed
message, with no paths, secrets, configuration, or capability results. Keep
TLS verification enabled, impose bounded request timeouts, and do not follow
redirects. For the exact marker URL on the staging subdomain, require an
unauthenticated `401` with a Basic challenge, then use the operator's
interactive authentication to confirm that the response is executed PHP with
the expected marker, not source text or a cached response. Do not use the
existing static page or a `403` as proof of protection. Request the same
filename at `https://andritechenthusiast.com/fintrack/<filename>` without
credentials, and do the same for every other applicable route. The apex and
other routes must have a clear, independently verified access disposition and
must not return the marker or PHP source. Stop and remove the marker if any
check fails or is unclear; do not proceed to diagnostics.

Only after the marker checks pass may the operator replace the contents of
that same temporary file with a minimal, non-cacheable T165 diagnostic. This
must use the effective HTTPS web PHP runtime, make no database connection,
and emit only a fixed pass/fail schema. Do not output `phpinfo()`, environment
values, credentials, authorization data, private file contents, or raw
responses. Verify PHP `^8.3`; `fileinfo`, `gd`, `pdo`, `pdo_mysql`, `zlib`,
and `iconv`; PDO's `mysql` driver; and GD JPEG, PNG, and WebP capabilities
plus the application-required functions (`imagecreatefromstring`,
`getimagesizefromstring`, `imagejpeg`, `imagepng`, `imagewebp`,
`imagealphablending`, `imagesavealpha`, and `imagedestroy`). Report the PHP
SAPI and verify the configured image-processing memory limit is positive and
usable. Check required environment-variable presence only, without printing
values. Report each independent result and all mismatches; hPanel values are
not substitutes for these runtime checks.

Also report pass/fail for the exact document-root match, private sibling
readability, and configured private storage resolving outside every public
root. Check the approved release path
`fintrack-staging-private/releases/e546b93f/` and the exact files or
configuration needed for those checks. If the release or a required target is
not already present, report `BLOCKED` / `NOT RUN`; do not deploy files, create
storage, relax permissions, or claim a pass. Do not expose paths or private
contents in probe output.

Use one non-overwriting probe file and remove only that file on success,
failure, or catchable interruption. Verify its absence on disk and make
scoped HTTPS checks of the same staging, apex, and other applicable routes
after cleanup. Those checks must establish that neither marker, PHP source,
nor diagnostic output is still served; a `401` or `403` alone does not prove
removal. Treat cleanup or absence-verification failure as a failed check,
preserve the original check status, and report cleanup failure distinctly.
Return sanitized per-route and per-requirement outcomes plus overall
`PASS`, `FAIL`, or `BLOCKED`. Stop on any failed or unmet prerequisite; do not
change Basic Auth, `.htaccess`, DNS, hosting settings, auto-deploy, or unrelated
site files. This exception is limited to T165 and does not authorize the
release cutover, database work, or any T166-T169 action.

### Hosted gates still pending

- Application readiness remains pending: apply only an approved migration
  package after database preflight, create/provision the first account, and
  complete an authenticated application smoke test.
- Decide on a hosted OCR approach before enabling payslip uploads; the
  operator reports `tesseract` and `pdftoppm` are absent at `/usr/bin`.
- Verify the staging database engine/version, schema identity/history, SQL
  mode, charset, and collation using separately approved read-only access.
- Review the HTTPS rewrite and Basic Auth interaction; verify authenticated
  routes/assets and HTTPS session/cookie behavior after approved cutover.
- Keep database migration/import separately gated. Inspect the actual target
  schema and history, choose only an applicable tested package, verify backup
  and target identity, and obtain separate import approval. Stop on the first
  SQL error or unexpected warning; never replay a partial or unknown schema.

## Production workflow

Production deployment is not currently claimed as ready. Hostinger PHP,
MySQL, extensions, storage, SSH, backup, and restore capabilities are not
verified. Deployment credentials must remain in the protected GitHub
`fintrack-production` environment.

The prepared workflow is manual-only and dispatches to a protected environment.
It does not deploy automatically on push and contains no production host,
username, password, SSH key, or database credential. It is not used for the
staging procedure above.
