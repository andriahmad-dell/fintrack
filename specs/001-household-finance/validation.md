# FinTrack validation checkpoint

## Database-free checks

- Phase 16 unit/contract: 5 tests, 32 assertions, passed.
- Phase 16 database-free workflow: 2 tests, 25 assertions, passed.
- T019 isolated MySQL fixture:
  1 test, 9 assertions, passed with strict preflight and fresh-connection cleanup.
- T019 migration setup: 001_initial_schema.sql, 003_bills.sql, and
  005_consumption.sql applied to an isolated loopback schema.
- Profile T018: 2 tests, 28 assertions, passed.
- T145 end-to-end monthly review:
  `phpunit tests/integration/MonthlyReviewEndToEndTest.php --filter testEnterReloadAndPersistMonthlyReviewExactTotals`
  passed 1 test, 14 assertions on `fintrack_t021_closeout_test`.
  Entered via real controllers/routes, reloaded through `/reports`, and verified
  exact May 2026 income, actual spending, planned/actual budget, variance, and
  planned-versus-actual basis values. Teardown and fresh baseline passed.
- T147 running-app responsive/accessibility:
  Real signed-in app on `127.0.0.2:18176`, T021 synthetic data, measured at
  375x812 and 1366x768. Dashboard, accounts/entry, payslip, consumption,
  house/apartment rentals, and salary passed 12/12 page/viewpoint combinations
  at 4/4 checks: 48/48 total, 100%. No horizontal overflow; shared CSS loaded;
  controls named; visible keyboard focus reached.
- Session closeout fix:
  `ProfileSession::signIn()` now regenerates first and preserves CSRF plus
  owner/session-version. Profile auth contract tests passed 8 tests, 26 assertions.
- Style/diff: `git diff --check` passed.

## Quickstart unavailable or unverified

- Hostinger PHP runtime and plan capabilities: unavailable.
- Production deployment: not executed and not production-ready.
- Real application database/production data: not accessed.
- Synthetic seed-to-dashboard/cutover fixtures:
  T154 passed 1 test with 5 assertions.
  T155 passed 1 test with 2 assertions.
  Both used `fintrack_t020_seed_test` with strict identity/grant/baseline
  preflight and fresh-connection cleanup.
- Browser server route run: static/narrow responsive rendering was checked;
  full end-to-end production route automation is unavailable until the local
  app server and test authentication fixture are provisioned.

## Hostinger go/no-go

Decision: **NO-GO**.

- Actual Hostinger PHP/MySQL/extension/upload/memory/HTTPS/private-storage and
  staging capabilities are not verified.
- Public sign-in throttling is not implemented or tested.
- The GitHub workflow is prepared only: no hosted staging rehearsal,
  migration dry-run, private-storage rehearsal, smoke test, or explicit
  production dispatch approval is recorded. User-supplied file-backup evidence
  is recorded below; restore is not rehearsed.
- No Hostinger staging environment or production credentials were accessed.

## Hostinger staging package preparation (2026-12-29)

- **Workspace PASS**: `C:\fintrack-staging`, branch `staging/hostinger`;
  `e546b93f` is an ancestor. Existing `composer.json` classmap and
  `public/index.php` split-root diffs were preserved.
- **Candidate PASS (Windows packaging only)**:
  `C:\fintrack-staging-package-e546b93f-20261229`. Source revision
  `e546b93ff7f8fc29a7ee77881f31a74fa3db421e`, with local diffs to
  `composer.json` and `public/index.php`; this is not a pristine build of the
  commit. `bin/package-hostinger-staging.ps1` copied only
  `index.php`, `assets/css/app.css`, and `assets/js/app.js` into the public
  tree; it built private `src/` and a fresh no-dev `vendor/` from the unchanged
  Composer lock. The generated classmap and 241 payload SHA-256 entries were
  independently verified. Lock SHA-256:
  `43f874b67ef4a739fdbf0a3dd601ecf33cb09b06a2c35157b7d0c53c0a645331`.
- **Windows layout check PASS, not Linux evidence**: candidate PHP lint,
  private bootstrap, representative Composer classes, `/login` dispatch with
  a no-connection database stub, public-root constructor arguments, and
  synthetic private storage checks passed. Uploads remained disabled; no
  database connection, migration, upload, or cleanup was performed.
- **Initial Linux validation BLOCKED (superseded)**: at the earlier check, no
  PHP CLI image was cached, so the package was not copied into Linux. No image
  was pulled, no WSL distro was started or used, and no unrelated database
  container was reused.
- **Runbook update PASS**: `docs/deployment.md` records the user-supplied
  pre-cutover archive evidence and its limits, documents the static HTTPS
  test-page challenge, preserves Hostinger Basic Auth, and defines FinTrack-only
  stop/rollback actions. No hosted test page or request was made.
- **Hosted PHP, file cutover, post-cutover checks, database preflight/import:
  NOT RUN**. These remain separate approval gates. Repository-root auto-deploy
  remains off.

## T163 initial pinned-base check (superseded)

**Initial result: BLOCKED (superseded by the approved retest below).** The
individual package and no-connection smoke checks below passed, but the exact
base image did not provide all PHP extensions required by the packaged
`composer.json`.

- **Workspace/candidate**: checkout remained `C:\fintrack-staging` on
  `staging/hostinger`; the pre-existing worktree changes were preserved.
  Candidate `C:\fintrack-staging-package-e546b93f-20261229` was not rebuilt or
  edited. Before and after the container run, all 241 payload files matched
  `build-manifest.json` by path, size, and SHA-256; the exact inventory and
  three-file public allowlist matched.
- **Docker isolation PASS**: `docker context show` returned `desktop-linux`;
  `docker context inspect --format '{{.Endpoints.docker.Host}}' desktop-linux`
  returned the local named pipe `npipe:////./pipe/dockerDesktopLinuxEngine`;
  no `DOCKER_HOST`, `DOCKER_CONTEXT`, `DOCKER_TLS_VERIFY`, or
  `DOCKER_CERT_PATH` override was set. `docker info --format '{{.OSType}}'`
  returned `linux`.
- **Image/runtime**: exact reference and inspected image ID were
  `docker.io/library/php@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be`;
  `docker image inspect docker.io/library/php@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be --format '{{.Id}}|{{json .RepoDigests}}'`
  returned that image ID and digest. `docker create --pull=never --network none
  --name fintrack-t163-linux-20261229-d1a37b65 --entrypoint sh
  docker.io/library/php@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be
  -c 'while :; do sleep 3600; done'` created the dedicated container; it used
  no mounts, published ports, or credentials.
  `docker exec 380e855275dc14289054f9b8f725c5bef571ef7aa42c68b8b9a0a36c8cf85fbb php -v`
  reported PHP `8.3.38`;
  `docker exec 380e855275dc14289054f9b8f725c5bef571ef7aa42c68b8b9a0a36c8cf85fbb php -m`
  showed the extensions listed below.
  `docker cp C:\fintrack-staging-package-e546b93f-20261229
  380e855275dc14289054f9b8f725c5bef571ef7aa42c68b8b9a0a36c8cf85fbb:/opt/fintrack-candidate`
  copied the candidate into the container's own filesystem. Its copied tree
  was case-sensitive.
- **Package checks PASS**: the 241 manifest-listed files had safe normalized
  paths, matching byte sizes and SHA-256 hashes, with no missing, extra, or
  duplicate payload files. Public inventory was exactly `index.php`,
  `assets/css/app.css`, and `assets/js/app.js`.
  `docker exec 380e855275dc14289054f9b8f725c5bef571ef7aa42c68b8b9a0a36c8cf85fbb php -l
  /opt/fintrack-candidate/public_html/fintrack/index.php` reported no syntax
  errors. Transient inline PHP verifiers (not saved in the candidate) checked
  the manifest, bootstrap/autoload, `/login`, and storage behavior.
- **Bootstrap/app smoke PASS**: the packaged bootstrap set `FINTRACK_ROOT` to
  `/opt/fintrack-candidate/fintrack-staging-private/releases/e546b93f`;
  Composer's loader came from that release's `vendor/`, and `Account` and
  `Router` loaded from its `src/` tree through the shipped optimized classmap.
  A transient inline harness supplied a database stub, dispatched `GET
  /login` with status 200, and captured both storage constructors receiving
  the actual `/opt/fintrack-candidate/public_html/fintrack` document root.
  No database connection was made.
- **Storage checks PASS**: the actual profile-photo and payslip guards resolved
  synthetic private roots outside the complete synthetic `public_html` tree
  and rejected roots under its document root. Both profile storage and payslip
  uploads remained disabled. The harness used synthetic paths only and did
  not upload files or run application cleanup.
- **Runtime extension blocker**: the image included `fileinfo`, `pdo`, and
  `zlib`, but not `gd` or `pdo_mysql`; both are required by the packaged
  Composer manifest. No extensions or dependencies were installed. These
  missing extensions block full Linux runtime validation; do not treat the
  smoke checks as proof that the package is ready to run on this image.
- **Cleanup/result**: both containers created for this validation were
  removed; the preflight-only container was removed before candidate copy and
  the dedicated test container was removed after checks. No database, volume,
  image, or candidate file was changed. No migrations, uploads, browser tests,
  WSL commands, or hosted actions were run.

## T163 approved local Docker retest

**Overall: PASS; T163 complete.** The candidate was tested unchanged with a
local PHP runtime satisfying its packaged platform requirements.

- **Preflight PASS**: checkout was `C:\fintrack-staging` on
  `staging/hostinger`; existing changes were preserved. The effective Docker
  context was `desktop-linux`, endpoint
  `npipe:////./pipe/dockerDesktopLinuxEngine`, and daemon OS `linux`. No
  `DOCKER_HOST`, `DOCKER_CONTEXT`, `DOCKER_TLS_VERIFY`, or `DOCKER_CERT_PATH`
  override was set. Only the previously tested pinned PHP base was cached.
- **Build identity**: base reference
  `docker.io/library/php@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be`;
  base local image ID `sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be`.
  A minimal empty build context outside the repository and candidate was used;
  the Dockerfile was passed on stdin, with no repository/candidate files or
  credentials in the context. Build command:
  `docker build --pull=false --network default --tag fintrack-t163-php83-test:20261229-8ec5fe19 --file - C:\Users\USER\AppData\Local\Temp\fintrack-t163-build-8ec5fe19`.
  Recipe:
  ```dockerfile
  FROM docker.io/library/php@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be
  RUN set -eux; apt-get update; apt-get install -y --no-install-recommends $PHPIZE_DEPS libfreetype6-dev libjpeg62-turbo-dev libpng-dev; docker-php-ext-configure gd --with-freetype --with-jpeg; docker-php-ext-install -j$(nproc) gd pdo_mysql; rm -rf /var/lib/apt/lists/*
  ```
  Build-time network use was limited to `apt-get update/install` against the
  base's configured Debian Trixie repositories at `deb.debian.org` (Trixie,
  Trixie updates, and Trixie security); no other network commands or
  repositories were used.
- **Test image**: tag
  `fintrack-t163-php83-test:20261229-8ec5fe19`; local image ID
  `sha256:ed993453c67ada1c789f8fb2bc08a3aaaf8a9bf89141d6d4f380ee808d73734b`;
  inspected local RepoDigest
  `fintrack-t163-php83-test@sha256:ed993453c67ada1c789f8fb2bc08a3aaaf8a9bf89141d6d4f380ee808d73734b`.
  The local image ID and RepoDigest were recorded separately.
- **Runtime requirements PASS**: `docker exec d4711c6ad4e9e70e4f8c5fde7c781fa8ef2f5a031b4bd9de0bbbedee7f427ce8 php -v`
  and `docker exec d4711c6ad4e9e70e4f8c5fde7c781fa8ef2f5a031b4bd9de0bbbedee7f427ce8 php -m`
  reported PHP `8.3.38`, satisfying packaged `php: ^8.3`.
  A transient inline PHP check read the packaged `composer.json` and verified
  every extension requirement: `ext-fileinfo`, `ext-gd`, `ext-pdo`,
  `ext-pdo_mysql`, and `ext-zlib`. `PDO::getAvailableDrivers()` included
  `mysql`. No database connection was made.
- **Container isolation PASS**: dedicated container
  `fintrack-t163-rerun-20261229-07d36aaa`, ID
  `d4711c6ad4e9e70e4f8c5fde7c781fa8ef2f5a031b4bd9de0bbbedee7f427ce8`, was
  created with `docker create --pull=never --network none --name
  fintrack-t163-rerun-20261229-07d36aaa --entrypoint sh
  fintrack-t163-php83-test:20261229-8ec5fe19 -c 'while :; do sleep 3600; done'`;
  it had no mounts, published ports, or credentials. Candidate copy command:
  `docker cp C:\fintrack-staging-package-e546b93f-20261229 d4711c6ad4e9e70e4f8c5fde7c781fa8ef2f5a031b4bd9de0bbbedee7f427ce8:/opt/fintrack-candidate`.
  The copied filesystem was case-sensitive.
- **Package checks PASS**: all 241 manifest entries passed safe normalized
  path, byte-size, and SHA-256 validation with no missing, duplicate, or extra
  files. The public inventory was exactly `index.php`,
  `assets/css/app.css`, and `assets/js/app.js`. The copied manifest SHA-256
  was `5b74af51bebf1b85c906ee1d29e7cca6572e1f09b764ec37c95d499803c6babd`.
  `docker exec d4711c6ad4e9e70e4f8c5fde7c781fa8ef2f5a031b4bd9de0bbbedee7f427ce8 php -l /opt/fintrack-candidate/public_html/fintrack/index.php`
  reported no syntax errors.
- **Bootstrap/app smoke PASS**: `FINTRACK_ROOT` resolved to
  `/opt/fintrack-candidate/fintrack-staging-private/releases/e546b93f`.
  Composer's loader came from private `vendor/`; the optimized classmap and
  `Account`/`Router` sources resolved under private `src/`. The packaged
  `Smalot\PdfParser\Parser` dependency loaded from private `vendor/`. A
  transient no-connection harness dispatched `GET /login` with status 200,
  used only a database stub, and captured both storage constructors receiving
  `/opt/fintrack-candidate/public_html/fintrack`.
- **Storage checks PASS**: actual profile-photo and payslip guards resolved
  synthetic private roots outside the entire synthetic `public_html` tree and
  rejected roots under the synthetic public document root. Profile storage
  and payslip uploads remained disabled. No upload or application cleanup ran.
- **Post-test integrity/cleanup**: all 241 host candidate files still matched
  the manifest and the exact inventory; candidate was not rebuilt or edited.
  The dedicated container and empty temporary build context were removed.
  The local test image is retained under the tag above; it was not pushed.
  No database, migrations, hosted probes, WSL commands, or deployment actions
  were used.

## Pre-cutover backup evidence

**Backup verified; restore not rehearsed.** User-provided Hostinger SSH output
reported `fintrack.tar: OK` for
`~/domains/andritechenthusiast.com/fintrack-backups/pre-cutover-20261228T141710Z-N0Uxrj/fintrack.tar`;
a later read-only `tar -df` comparison reportedly had no differences for
archived entries. This was not independently checked in this local pass.
It does not verify a restore or a database backup. Hosted checks and any
staging cutover remain separately approval-gated.

## T165 — Hostinger web PHP check

**Status: PASS; T165 complete.** The following results and configuration are
operator-provided from a one-time web-runtime probe on 2026-12-31. They were
not executed or independently verified by the assistant. The probe was a
uniquely named temporary PHP file in the protected staging document root:
a harmless marker ran first, followed by a fixed-schema diagnostic that
reported only sanitized results and made no database connection.

Three prior operator attempts stopped safely and cleaned up: the first due to
a probe template-check bug, the second because CageFS lacks `/dev/fd`, and the
third because LiteSpeed ignored `.user.ini`, leaving settings unloaded. The
final approach used the LiteSpeed `php_value auto_prepend_file` setting in the
staging `.htaccess`.

Final sanitized operator output:

```text
MARKER_GATE_SUB=PASS
MARKER_EXEC_SUB=PASS
MARKER_APEX=PASS(PLACEHOLDER)
DIAG_GATE_SUB=PASS
DIAG_APEX=PASS(PLACEHOLDER)
PHP_VERSION=8.3.38
PHP_SAPI=litespeed
PHP_VERSION_OK=PASS
EXT_FILEINFO=PASS
EXT_GD=PASS
EXT_PDO=PASS
EXT_PDO_MYSQL=PASS
EXT_ZLIB=PASS
EXT_ICONV=PASS
PDO_MYSQL_DRIVER=PASS
GD_JPEG=PASS
GD_PNG=PASS
GD_WEBP=PASS
GD_GETIMAGESIZEFROMSTRING=PASS
GD_IMAGECREATEFROMSTRING=PASS
ARGON2ID=PASS
DOCROOT_MATCH=PASS
SCRIPT_DIR_MATCH=PASS
AUTO_PREPEND_MATCH=PASS
ENV_MARKER=PASS
ENV_REQUIRED_KEYS=PASS
ENV_DB_PASSWORD_PRESENT=PASS
APP_ENV_STAGING=PASS
PAYSLIP_UPLOADS_OFF=PASS
STORAGE_PROFILE=PASS
STORAGE_PAYSLIP=PASS
INFO_PROCESS_OWNER=match
RELEASE_BOOTSTRAP_READABLE=PASS
INFO_TESSERACT=absent
INFO_PDFTOPPM=absent
DIAG_SCHEMA=PASS
RUNTIME_OVERALL=PASS
CLEANUP_LOCAL=PASS
CLEANUP_HTTPS_SUB_AUTH=PASS(http_401)
CLEANUP_HTTPS_SUB_GATE=PASS
CLEANUP_HTTPS_APEX=PASS(http_200)
CLEANUP=PASS
OVERALL=PASS
```

The operator additionally reports that authenticated `/login` renders the
FinTrack sign-in page. Cleanup's authenticated request returned the
application's own `401` for the deleted path; deletion was verified on disk
and over HTTPS. The marker and diagnostic checks passed on staging and the
apex route returned the placeholder disposition. Probe cleanup passed.

### Operator-applied hosted settings design

- `fintrack-staging-private/config/.env.staging` is mode `0600` and stores
  `KEY=VALUE` settings. It contains `APP_ENV=staging`, database settings
  targeting `127.0.0.1:3306` and the staging schema, explicit profile and
  payslip storage paths under `fintrack-staging-private/storage/`, and
  `FINTRACK_PAYSLIP_UPLOADS_ENABLED=0`. Secret values are intentionally not
  recorded here.
- `fintrack-staging-private/config/env.php` is mode `0600`, emits no output,
  and calls `putenv()` for each setting. The web prepend references this
  private file; the CLI prepend does likewise.
- Web PHP runs under LiteSpeed. `.user.ini` is not applied by this runtime.
  The staging `.htaccess` uses `php_value auto_prepend_file` inside
  `<IfModule LiteSpeed>` and denies serving `.user.ini` with a `<Files>`
  rule. `.user.ini` remains only as an inactive fallback.
- SSH configuration commands must use
  `/opt/alt/php83/usr/bin/php -d auto_prepend_file=<private env.php path>`.
  The default SSH `php` is PHP 8.1 and is not suitable for this release.
- The staging database password was changed before settings were configured.
  The database user is scoped to the staging schema. No database connection
  or migration ran as part of T165.
- The private root is mode `0711`; `config`, `holding`, `incoming`,
  `releases`, `storage`, and backups are mode `0700`/`0600`. The operator
  reports the web process owner matches; reducing the private root from
  `0711` to `0700` is a follow-up.

**T165 web runtime verified; application readiness remains pending.**
Migrations have not run, no first account exists, and the application smoke
test remains outstanding. Payslip uploads remain disabled.

### Candidate production requirements checklist

Requirements were read from the unchanged candidate's `composer.json`,
`composer.lock`, and `vendor/composer/installed.json`; no candidate files or
dependencies were copied to Hostinger.

- Root PHP constraint: `^8.3`.
- Root PHP extensions: `ext-fileinfo: *`, `ext-gd: *`, `ext-pdo: *`,
  `ext-pdo_mysql: *`, and `ext-zlib: *`.
- Production libraries: `smalot/pdfparser: ^2.15`, locked and installed at
  `v2.15.0`; `symfony/polyfill-mbstring: ^1.18`, locked and installed at
  `v1.44.1`.
- Transitive platform requirements: `smalot/pdfparser` requires
  `ext-iconv: *`, `ext-zlib: *`, and PHP `>=7.1`; the polyfill requires
  `ext-iconv: *` and PHP `>=7.2`. It provides `ext-mbstring: *`, so the
  installed polyfill satisfies that capability without requiring native
  `ext-mbstring`.
- `composer.lock` platform requirements match the root PHP and extension
  requirements; `platform-dev` is empty. Installed metadata has exactly the
  two locked production packages and marks `dev: false`; the 62 lockfile
  development packages are excluded. No version constraint discrepancies
  were found. Extension constraints are `*` (no minimum extension versions
  specified).
- GD usage in `src/domain/profile/ProfileImageValidator.php` requires JPEG,
  PNG, and WebP support: `gd_info()` format capabilities plus
  `imagecreatefromstring`, `getimagesizefromstring`, `imagejpeg`, `imagepng`,
  `imagewebp`, `imagealphablending`, `imagesavealpha`, and `imagedestroy`.
  Profile and payslip MIME inspection also uses `finfo`. Image processing
  requires a positive usable `memory_limit`; the code calculates capacity
  dynamically and does not specify a fixed minimum.
- Additional web-runtime observations required by T165: actual HTTPS PHP
  version and SAPI; presence of required environment variables without
  exposing their values; private sibling readability; and storage resolution
  outside every public root. These are runtime checks, not Composer platform
  constraints.

## Staging file cutover evidence

**Operator-reported staging file cutover: PASS. Application readiness remains
pending.** Release folder `e546b93f` maps to the `add-spec-kit` base commit
`e546b93` plus hosting commit `3f3fd5a` on `staging/hostinger`. The package was
built from the working tree; the operator verified that the Git file IDs for
`public/index.php` and `composer.json` match the deployed candidate. The
candidate contains no `.env*` files. This identity evidence does not establish
application configuration or database readiness.

The operator supplied these cutover outcomes:

```text
APEX_MODE=PLACEHOLDER
ROUTE_BASELINE=PASS
FILES_INSTALLED=PASS
HTACCESS_UPDATED=PASS
UNAUTHENTICATED_GATE=PASS
AUTHENTICATED_ASSET=PASS
OVERALL=PASS
```

The existing access gate remained in place on both staging routes. At the time
of cutover verification, authenticated `/login` returned the application's
generic JSON error because settings and a database schema/migrations were not
configured. Settings have since been configured as recorded in T165; migrations,
first-account provisioning, and an application smoke test remain pending.
Therefore the staging file cutover passed, while application readiness remains
pending. T165-T169 checkbox states were unchanged at that cutover checkpoint.

## T166 cutover evidence and reconciliation

**Status: PASS; T166 complete.** The following cutover and read-only SSH results
were provided by the operator for 2026-12-31 and are recorded as supplied; they
were not independently re-run. The operator reports that hosted checks ran
read-only over SSH and temporary scripts and the checksum file were deleted
afterwards; local traceability was a separate Copilot read-only comparison.
All T166 criteria are MET:

- **MET — T162-T165 complete**: all four task checkboxes are checked in
  `specs/001-household-finance/tasks.md`.
- **MET — Verified staging-only backup before cutover**:
  `fintrack-backups/pre-cutover-20261228T141710Z-N0Uxrj/fintrack.tar`,
  SHA-256
  `acf97d90e357d413e462929d71edccdc2b77421be5c2b90359fae0d8901e1a38`.
  The operator reports all 3,999 archive entries are under the single
  top-level `fintrack/`, the previous staging document root, including its
  `.git/`; `fintrack.tar: OK` and a read-only `tar -df` comparison with no
  differences were also reported. Restore has not been rehearsed.
- **MET — Explicit approval**: the operator attests that the 2026-12-28
  cutover was explicitly approved before it ran.
- **MET — Public allowlist installed**: only the three allowlisted files were
  installed by the cutover. The seven-file document-root inventory also
  contains four existing/hosting files. The allowlisted files match the
  candidate manifest:

  | Public file | SHA-256 |
  |---|---|
  | `index.php` | `2118a10d8663876d80030be3f93cc74c92a2037ae6c79a77edb7af3c8bda3cee` |
  | `assets/css/app.css` | `55212a9b16a0ba4b4b48c8ca5d5206447878bcefca4efb858b6ff0c45eaf3563` |
  | `assets/js/app.js` | `e19c6df00acd56daea9023207d43b53176222b23c82fb72c5217955f18674155` |

  `.htpasswd` (pre-existing since 2026-12-27) and `staging-check.html`
  (pre-existing since 2026-12-28 06:42) were not changed. `.htaccess` continued
  to contain the gate; its LiteSpeed prepend change was made later for T165.
  `.user.ini` was added for T165 as an inactive fallback.
- **MET — Private release present and checksummed**: the release is at
  `fintrack-staging-private/releases/e546b93f/` and contains 238 files. The
  238-line `C:\fintrack-ops\t166\release-e546b93f.sha256` generated from the
  candidate manifest has SHA-256
  `c5c23bf1d5c37ba15d1cfcbf2594bf90c54eafbd441dbd059b40f3f6b0eb852f`;
  operator-reported `sha256sum -c --strict` returned
  `RELEASE_CHECKSUMS=PASS`.
- **Release identity clarification**: the folder is named `e546b93f`, but its
  content is commit `3f3fd5a`; the folder name is retained as a release label.
  Of 166 non-vendor files, 126 match `3f3fd5a` byte-for-byte and the remaining
  40 match after converting Windows CRLF line endings to LF. No content differs
  from `3f3fd5a`; none of the three public files matches only `e546b93`.
  The candidate's recorded local diffs were line endings. The `composer.json`
  classmap change is committed in `3f3fd5a`.
- **MET — Password gate preserved**: the existing access gate remained in
  place, `.htpasswd` was not changed, and the staging `.htaccess` still
  contained the gate.
- **MET — Unrelated sites preserved**: the operator reports zero changed files
  under `domains/andritechenthusiast.com` outside FinTrack paths since
  2026-12-28 14:10 UTC, zero changes under
  `domains/jeda.andritechenthusiast.me` since that time, and no change to the
  parent `public_html/.htaccess` (last modified 2026-12-27). Reported HTTP
  results: main site `200`, `/jeda/` `200`, and
  `jeda.andritechenthusiast.me` `302`.

**MET — Later T165 change is separate**: the `<IfModule LiteSpeed>`
`php_value auto_prepend_file` addition was made after the cutover; it does not
change the T166 cutover scope or the reported preservation of the gate.

**File cutover verified; application readiness remains pending.** Migrations,
first-user provisioning, and an application smoke test remain outstanding.
For T167, the operator reports that the subdomain returns `403` for
`.htpasswd`, `.user.ini`, and `.htaccess`, authenticated and unauthenticated.
At apex `/fintrack/`, each returns `200`, but none of the response bodies
matches the corresponding file hash. The later T167 apex probes are recorded
in the T167 staging verification section below.

## MariaDB migration package rehearsal (local; not import approval)

This package is separate from the hosted release candidate above. Its copied
location is `C:\fintrack-ops\packages\fintrack-mariadb-fresh-v1\`; all 16
migration files were verified against `manifest.json`, whose SHA-256 is
`71a37ede0c656c4b8245ce64bed745b9215a4a1ef191638e3f2f12a083c757e4`.
The manifest source commit is `e546b93ff7f8…`; the package is for fresh
MariaDB installations only.

| Order | Migration | SHA-256 |
|---:|---|---|
| 1 | `001_initial_schema.sql` | `d8c8d7be3b1f89d5444741b87e5efc69f85a9b4fcb547a4d12869091ddf847f0` |
| 2 | `002_profiles.sql` | `ae8f0ce125967ad049ac10d33cfb4d1c76148f1130bdcc023cf6f08607dbf95a` |
| 3 | `003_bills.sql` | `a28016208793c12be2fd6c0e0edacb68fdfb9dfb7841d5b68e4d1454b0b1da52` |
| 4 | `004_payslip_review.sql` | `0482e0ffda4ebef032dbc3bd8ccfdabecb6ef45be719c2eb218c02c7749afb96` |
| 5 | `005_consumption.sql` | `a7f39eb2fb4f446a5e0cd3e0d11c9b77996684f0568ff888e2516851e5ec5210` |
| 6 | `006_rentals.sql` | `086b06b9cba4ce0e0a4d02624e895aa194969f63468071d73ae2548c6a9e7c3c` |
| 7 | `007_goals.sql` | `d879515853c488c59e4953f81d2c81cb4d0785b5ceea7732930e263b8b876055` |
| 8 | `008_contributions.sql` | `4479a5ec56af2a047bacc6a59af2ed499879540ff4ecf5f34ea30d57be8c28e6` |
| 9 | `009_goal_progress_audit.sql` | `c47fd4a2821f9c68dc50e0e26af8331f20a7fe492ad0a134f7416c77e56bad22` |
| 10 | `010_report_periods.sql` | `a2ae1b51d710f981325656dec1083d5a0e8d3ea1ceefad8c64bfe61463651400` |
| 11 | `011_record_change_audit.sql` | `03d6c6d3aba58bde598bd050ce39e1b77cd837b431cf5d3399e41f5bcad37e30` |
| 12 | `012_budget_line_retirement.sql` | `558e0477f18b4e239cf69ea45a9bc5c56d53cfdd03a1a6b95a7f5e58ae6438f` |
| 13 | `013_income_void_status.sql` | `26127aefd6b69fc840ba416ffe214019671771478a0df22e251d24e40937b550` |
| 14 | `mariadb/014_bill_cancellation_status.sql` | `4ef1076aaaea867105170705ab00bfbb86f5f8e23b4bca20a47ba0991f099815` |
| 15 | `015_rental_property_archive.sql` | `3aa8096958578ea153614032f618fcfcfdcf5744d2aa25fea414777cf962f537` |
| 16 | `mariadb/016_zakat_estimates.sql` | `97584c89deaded20409f70dee9a72fc96ec775e33316a84f6904ae8b67d0f2ca` |

Local rehearsal on `12.3.4-MariaDB-ubu2404` ran migrations `001`-`016` once
with zero SQL warnings. The session SQL mode was
`NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION`; schema defaults were
`utf8mb4` / `utf8mb4_unicode_ci`. Bill cancellation and CHECK behavior, plus
Zakat current/historical uniqueness, independent-key, and replacement checks,
passed; synthetic DML was rolled back. Migration `014` uses
`DROP CONSTRAINT ck_bills_settlement_fields`. Migration `016` defines generated
`current_period` using `RTRIM(period)`.

No application smoke test ran against this schema. The test-only guard in
`tests/Support/ZakatMySqlTarget.php` rejects variant `016` at line 138;
runtime Zakat queries do not read `current_period`. The MariaDB CLI TLS warning
remains unresolved, and hosted migration-session settings are unverified.
This local rehearsal is not authorization to import. T169 may import only this
package, and only after T168; never import
`src/persistence/migrations` directly to MariaDB because its `014` and `016`
versions fail there.

## T168 hosted database preflight

**Status: PASS; T168 complete.** The following results were provided by the
operator from the approved, one-time read-only SSH preflight on 2026-12-31; they
were not independently re-run. PHP 8.3 CLI and PDO loaded the private staging
settings without printing secrets. Before connecting, the operator checked the
staging loader, `APP_ENV=staging`, and the expected database name. The script
set the session transaction read-only, started a read-only transaction, ran
only `SELECT`/`SHOW` statements, then rolled back. The temporary script was
deleted (`CLEANUP=PASS`, `EXIT=0`).

```text
ENV_LOADED                       PASS
DB_CONNECT                       PASS
SESSION_READ_ONLY                PASS
SERVER_VERSION                   12.3.4-MariaDB-log
VERSION_COMMENT                  MariaDB Server
DATABASE                         u952857351_fintrackstage
DATABASE_MATCH                   PASS
GLOBAL_SQL_MODE                  NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION
SESSION_SQL_MODE                 NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION
CHARACTER_SET_SERVER             utf8mb4
COLLATION_SERVER                 utf8mb4_unicode_ci
CHARACTER_SET_DATABASE           utf8mb4
COLLATION_DATABASE               utf8mb4_unicode_ci
CHARACTER_SET_CLIENT             utf8mb4
CHARACTER_SET_CONNECTION         utf8mb4
COLLATION_CONNECTION             utf8mb4_unicode_ci
CHARACTER_SET_RESULTS            utf8mb4
DEFAULT_STORAGE_ENGINE           InnoDB
LOWER_CASE_TABLE_NAMES           0
EXPLICIT_DEFAULTS_FOR_TIMESTAMP  1
INNODB_STRICT_MODE                0
INNODB_DEFAULT_ROW_FORMAT        dynamic
INNODB_FILE_PER_TABLE            1
CHECK_CONSTRAINT_CHECKS          1
FOREIGN_KEY_CHECKS               1
TIME_ZONE                        SYSTEM
SYSTEM_TIME_ZONE                 UTC
MAX_ALLOWED_PACKET               1073741824
AUTOCOMMIT                       1
TRANSACTION_ISOLATION             READ-COMMITTED
GLOBAL_READ_ONLY                 OFF
SCHEMA_DEFAULT_CHARSET           utf8mb4
SCHEMA_DEFAULT_COLLATION         utf8mb4_unicode_ci
COUNT_TABLES / SEQUENCES / VIEWS / ROUTINES / TRIGGERS / EVENTS   0 / 0 / 0 / 0 / 0 / 0
SCHEMA_EMPTY                     PASS
MIGRATION_HISTORY_TABLE          none
GRANT USAGE ON *.* TO <current_user> IDENTIFIED [REDACTED]
GRANT ALL PRIVILEGES ON `u952857351\_fintrackstage`.* TO <current_user>
PRIVS_MIGRATION                  PASS
PRIVS_RUNTIME                    PASS
GLOBAL_PRIVS_BEYOND_USAGE        none
ENGINE_MARIADB                   PASS
VERSION_VS_TESTED                SAME(12.3.4)
SQL_MODE_VS_REHEARSAL            SAME
SCHEMA_DEFAULTS_VS_REHEARSAL     SAME
PREFLIGHT_OVERALL                PASS
```

**Package applicability: applicable to this fresh staging schema; not import
approval.** Compared with the local rehearsal recorded above:

- **Version matches**: hosted `12.3.4-MariaDB-log` and rehearsed
  `12.3.4-MariaDB-ubu2404` are both MariaDB 12.3.4; the suffixes identify
  build/logging details.
- **SQL mode matches**: global and session mode are
  `NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION`, matching the rehearsal.
- **Character settings match**: host server and schema defaults are
  `utf8mb4` / `utf8mb4_unicode_ci`, matching the rehearsal. Client,
  connection, and result character sets are reported as `utf8mb4`; the
  operator reports the connection settings match the rehearsal. Checks and
  foreign keys are enabled.
- **Schema is fresh**: all reported object counts are zero and no migration
  history table exists, matching the package's fresh-install scope.
- **Privileges are scoped**: the account has `ALL PRIVILEGES` on this schema
  only, with no global privileges beyond `USAGE`; the operator's migration
  and runtime privilege checks passed.

At the time of this preflight, T169 remained separately gated; its later
execution is recorded below. Use only `fintrack-mariadb-fresh-v1` after T168;
do not import the repository's MariaDB-incompatible `014` and `016` directly.
The host and rehearsal both use non-strict SQL mode; the application must not
rely on the database to reject invalid or truncated values.

## T169 hosted migration import

**Status: PASS; T169 complete.** The operator reports explicitly authorizing
the import in chat on 2026-12-31: “I approve the T169 import of
fintrack-mariadb-fresh-v1 into u952857351_fintrackstage”. This is an
operator-provided record and was not independently re-run. The import used a
two-phase PHP 8.3 CLI script over SSH. Credentials came from the private
settings loader; no password was printed or passed as a command argument.

**Import safeguards:** Phase 1 wrote nothing. It verified the manifest SHA-256
and all 16 file hashes, parsed statements with an SQL-aware splitter, rejected
statements outside `CREATE TABLE`, `ALTER TABLE`, `CREATE`/`DROP INDEX`,
`INSERT`, `UPDATE`, `DELETE`, and session-only `SET`, and rejected `DELIMITER`
and executable `/*!` comments. It also checked the environment, server
version, database name, SQL mode, and empty schema. Phase 2 ran only after the
operator typed the exact import confirmation. It opened a fresh connection,
repeated the guards, wrote a pre-import snapshot, then applied the ordered
package, stopping on the first error, warning, or note before verifying the
result.

**Attempt history:**

1. `holding/t169-import-20261231T025753Z.log`: Phase 1 dry run only; the
   operator declined the confirmation, so nothing was written. Its 16-file,
   46-statement, 36-table plan matched the local cross-check.
2. `holding/t169-import-20261231T030001Z.log`: the first Phase 2 query failed
   with `2006 MySQL server has gone away` after the prompt-idle connection
   expired. It failed before the snapshot or any import statement, so nothing
   was written. The script was fixed to close before prompting, then reconnect
   and re-check.
3. `holding/t169-import-20261231T030856Z.log`: PASS, as recorded below.

```text
PHASE1                       PASS (nothing written; connection closed)
PHASE2_RECHECK               PASS (fresh connection; same server, database, SQL mode; schema still empty)
PREIMPORT_SNAPSHOT           PASS t169-preimport-20261231T030856Z.txt sha256=276713e54c374a704acb223f0878881185366778706c115d7f37fd18342a06da
APPLIED                      migrations/001_initial_schema.sql (9 stmts)
APPLIED                      migrations/002_profiles.sql (2 stmts)
APPLIED                      migrations/003_bills.sql (2 stmts)
APPLIED                      migrations/004_payslip_review.sql (1 stmts)
APPLIED                      migrations/005_consumption.sql (1 stmts)
APPLIED                      migrations/006_rentals.sql (14 stmts)
APPLIED                      migrations/007_goals.sql (2 stmts)
APPLIED                      migrations/008_contributions.sql (2 stmts)
APPLIED                      migrations/009_goal_progress_audit.sql (1 stmts)
APPLIED                      migrations/010_report_periods.sql (1 stmts)
APPLIED                      migrations/011_record_change_audit.sql (1 stmts)
APPLIED                      migrations/012_budget_line_retirement.sql (1 stmts)
APPLIED                      migrations/013_income_void_status.sql (1 stmts)
APPLIED                      migrations/mariadb/014_bill_cancellation_status.sql (3 stmts)
APPLIED                      migrations/015_rental_property_archive.sql (2 stmts)
APPLIED                      migrations/mariadb/016_zakat_estimates.sql (3 stmts)
TABLE_COUNT                  36
TABLES_MATCH_PLAN            PASS
FK_COUNT                     70
CHECK_COUNT                  45
INDEX_COUNT                  144
VIEW_ROUTINE_TRIGGER_EVENT   0/0/0/0
GENERATED_current_period     zakat_estimates: case when `status` = 'current' then rtrim(`period`) else NULL end
ROWS                         all tables empty
COLUMN_FINGERPRINT_SHA256    37a2fcc0371d79b3b27ddada9619d2b5051e80cf82173af9067f9fccb857faee
IMPORT_OVERALL               PASS
CLEANUP=PASS
EXIT=0
```

The pre-import snapshot was mode `0600` in `holding/` and records the server,
database, SQL mode, schema defaults, zero object counts, and package manifest
hash. The schema was empty before import as confirmed by T168 and both import
guards. The rollback was not needed; restoring this snapshot means dropping
every object in the staging schema, as the guarded rollback script does.

**Staging schema baseline for future comparison:** 36 tables, 70 foreign keys,
45 CHECK constraints, 144 indexes, and no views, routines, triggers, or events.
Column fingerprint SHA-256:
`37a2fcc0371d79b3b27ddada9619d2b5051e80cf82173af9067f9fccb857faee`.
The fingerprint hashes
`TABLE|COLUMN|COLUMN_TYPE|IS_NULLABLE|COLUMN_DEFAULT|EXTRA|GENERATION_EXPRESSION|COLLATION_NAME`
lines ordered by table name and column position. The hosted schema now matches
the package plan. At the time of import, application readiness still required
first-user provisioning and T167's authenticated flow and access checks;
subsequent evidence is recorded below.

## Staging first-user provisioning

**Status: PASS; staging first user provisioned.** The operator reports
explicitly approving first-user provisioning and running a guarded script over
SSH on 2026-12-31. The script was standalone because `scripts/` is not in the
hosted release and `scripts/provision-profile.php` has no staging-database
guard. This is operator-provided evidence and was not independently re-run.

**Method and safeguards:** Phase 1 checked the environment guard, expected
database, all 36 tables, and that `users` and `user_profiles` were empty; it
wrote nothing and closed the connection. The operator entered the email and
optional display name, and entered the password twice using hidden input.
Inputs were validated before writes: email was ASCII, at most 254 characters,
validated with `FILTER_VALIDATE_EMAIL`, and stored lowercase; display name was
optional UTF-8 up to 120 characters; password was at least 12 UTF-8 characters
and the confirmation was compared with `hash_equals`. The operator then typed
the exact confirmation `CREATE FIRST USER u952857351_fintrackstage`.

Phase 2 used a fresh connection, repeated the guards, and performed both
inserts in one transaction: an active `users` row with the current timestamp,
then a `user_profiles` row with the owner ID, display name, Argon2id password
hash using PHP defaults, and password-update timestamp. Before commit, the
script verified the login-lookup shape, `password_verify`, and exact row
counts; any failure rolled back.

```text
ENV_GUARD                  PASS
PHASE1                     PASS (36 tables; users and user_profiles empty; nothing written; connection closed)
INPUTS                     PASS
PHASE2_RECHECK             PASS (fresh connection; still first user)
USER_ID                    1
USER_STATUS                active
PROFILE_ROWS               1 (session_version 1)
HASH_ALGORITHM             argon2id (hash not printed)
LOGIN_LOOKUP_VERIFY        PASS (password_verify against stored hash)
PROVISION_OVERALL          PASS (committed)
CLEANUP=PASS
EXIT=0
```

The account is referred to here only as **the operator's account (user ID 1)**.
The private log is `holding/first-user-20261231T033253Z.log` (mode `0600`).
Undo was not used; if needed, the operator reports it is a guarded,
single-transaction delete of the profile and user by ID and email. Foreign keys
block deletion if dependent data exists.

At the time of provisioning, the HTTPS sign-in flow and hosted session cookie
were still pending T167; the later T167 verification is recorded below.

## T167 staging verification

**Status: T167 PASS (after the no-store fix).** The operator reports running
the read-only T167 checks over SSH on 2026-12-31 UTC, apart from one successful
sign-in. This is operator-provided evidence and was not independently
re-verified.

**Initial gate and application checks:** Without Basic Auth credentials,
`/`, `/login`, `/profile`, `/index.php`, `/assets/js/app.js`, and
`/staging-check.html` returned `401` with `WWW-Authenticate: Basic`.
Authenticated `app.css` and `app.js` returned `200` and matched the release.
Signed out at the application layer, `/profile` returned `401` rather than
redirecting to `/login`; `/login` returned `200` without PHP source in the
response. A wrong password returned `401`; a missing `_csrf` returned `419`.
A correct sign-in returned `303` to `/profile`, which returned `200`. The
session cookie was reported as `PHPSESSID`, `Path=/`, `Secure`, `HttpOnly`,
and `SameSite=Lax`; no cookie value is recorded here.

The first session-rotation check reported failure because its checker skipped
curl's `#HttpOnly_` cookie-jar prefix. The corrected retest confirmed that the
session ID changed after sign-in and passed; no session ID or hash is recorded.
The operator's browser check also confirmed the Basic Auth prompt, `/login`,
and sign-in as the operator's account (user ID 1).

With Basic Auth, none of the following private paths leaked; they returned
`401` or `403`: `.env.staging`, `config/.env.staging`, `.env`,
`config/env.php`, `composer.json`, `composer.lock`, `vendor/autoload.php`,
`src/config/*.php`, `index.php.bak`, `.htpasswd`, `.htaccess`, `.user.ini`,
`.git/HEAD`, `holding/`, and `releases/…/composer.json`.

**Cache bypass failure, diagnosis, and fix:** The initial unauthenticated
`/assets/css/app.css` request returned `200`, so the initial check did not
pass all gate criteria. The operator reports Cloudflare proxies the domain;
the Hostinger CDN is active but unused because Cloudflare is in front. The
plain CSS response was a Cloudflare cache hit (about 64,000 seconds old) for a
copy fetched with credentials; the origin had sent
`Cache-Control: public, max-age=604800`. A cache-busted CSS request returned
`401` with `BYPASS`, demonstrating that the origin gate was intact and the
public response came from the shared cache.

After operator approval, the guarded fix backed up `.htaccess` to
`holding/htaccess-before-nostore-20261231T041355Z` (mode `0600`) and inserted
the staging no-store block documented in [`docs/deployment.md`](../../docs/deployment.md)
after the Basic Auth lines and before `<IfModule mod_rewrite.c>`. With Basic
Auth, CSS, JS, and `/login` returned `200` with exactly one
`Cache-Control: private, no-store, max-age=0` header. Cache-busted unauthenticated
requests for `/`, `/login`, CSS, and JS returned `401`. The operator then
purged Cloudflare's cache for the CSS and JS URLs.

**Post-purge verification:** Plain unauthenticated requests for `/`, `/login`,
CSS, and JS all returned `401`; the gate check repeated afterwards still
returned `401`. Authenticated plain CSS and JS requests returned `200` with
`no-store` and Cloudflare `BYPASS`, and the CDN did not cache them again.
`PATCH_OVERALL=PASS` and `VERIFY_OVERALL=PASS`.

**Scope and apex checks:** The operator reports zero files changed outside the
FinTrack paths since 2026-12-28 14:10 UTC; the `jeda` tree and parent
`public_html/.htaccess` were unchanged. Staging docroot changes were limited to
the cutover `index.php` and CSS/JS assets, plus the T165 `.user.ini` and
`.htaccess` (including this T167 no-store block). All 11 probed apex
`andritechenthusiast.com/fintrack/...` paths returned `200 text/html` with the
Hostinger parked-domain title; none contained secret markers or FinTrack
markers. No FinTrack content was served there.

The initial CSS cache hit is retained here as a failure, not rewritten as a
first-time pass. The corrected no-store configuration and post-purge checks
passed; the recorded T167 result is **PASS after the no-store fix**.

### Known follow-ups before the next release

- `public/index.php` hardcodes `releases/e546b93f`, which breaks local runs;
  resolve the app root from an environment setting with `dirname(__DIR__)` as
  the fallback.
- Packaging must run `composer dump-autoload`; `autoload-dev` remains PSR-4.
  Check whether lowercase `src/` directory names break PSR-4 resolution on
  Linux for `main`.
- `cutover-v3.sh` and `rollback-v2.sh` must preserve
  `public_html/fintrack/.user.ini`, the `<IfModule LiteSpeed>`
  `php_value auto_prepend_file` block, and the `.user.ini` deny block in
  `.htaccess`.
- Packaging must refuse uncommitted tracked changes and name each release
  after its exact commit.
- OCR tools `tesseract` and `pdftoppm` are absent at `/usr/bin`; keep payslip
  uploads disabled until a hosted OCR approach is decided.
- The private root can be reduced from mode `0711` to `0700` because the web
  process owner matches.
- Merge the MariaDB-compatible `014` and `016` into the repository migrations
  (both forms also work on MySQL 8), then update the `ZakatMySqlTarget` guard so
  repository migrations and the import package stay identical.
- Build future releases with `git archive <commit>` to preserve LF line endings
  and name each release folder after that exact commit.
- The repository has no supported first-user path. Add a guarded
  `provision-first-user` mode, or ship `scripts/` with a staging/production
  database guard, before production.
- Failed sign-ins are not application-rate-limited. Staging relies on Basic
  Auth in front; production needs throttling or lockout.
- There is no sign-out control or route in the UI. Add a CSRF-protected POST
  sign-out that destroys the session.
- Signed-out `/` and `/profile` return a bare `401`. Redirect them to `/login`
  with `303` instead.
- Cloudflare proxies the staging domain. Keep staging no-store, or add a
  Cloudflare cache rule to bypass cache for `fintrack.andritechenthusiast.com`.
  Decide the production caching policy: static assets are cacheable only if
  they are not gated; never cache HTML or authenticated responses.
- `app.js` is served as `application/x-javascript`; consider `text/javascript`.
- The host has no `/dev/fd`; operational scripts must not use process
  substitution (`<(...)` or `>(...)`).
- The apex `andritechenthusiast.com` serves the Hostinger parked-domain page.
  This is outside FinTrack; note it only.
- The session cookie's `Secure` flag was verified on staging by T167. It still
  depends on `$_SERVER['HTTPS']`; consider forcing `Secure` in staging and
  production.
- Review application validation and persistence assumptions under non-strict
  SQL mode; treat this as hardening work, not a blocker for package
  applicability.
- Every future schema change needs a MariaDB-tested, numbered migration
  package and a migration-history mechanism; none exists yet. Never replay
  `001`-`016` against this schema.
- Compare the production schema against this baseline using object counts and
  the column fingerprint.
