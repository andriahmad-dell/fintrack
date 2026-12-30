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

**Status: PARTIAL OPERATOR EVIDENCE; T165 remains unchecked.** The following
is operator-provided evidence and was not executed or independently verified
by the assistant:

- Hostinger support confirmed `https://fintrack.andritechenthusiast.com/` as
  the staging HTTPS target, active TLS, and document root
  `~/domains/andritechenthusiast.com/public_html/fintrack/`. The root returned
  `403`; this does not establish that a new PHP probe is protected. Whether
  `https://andritechenthusiast.com/fintrack/` maps to the same directory was
  subsequently confirmed by the operator; no PHP probe protection is inferred
  from that route mapping.
- hPanel PHP Info reported PHP `8.3.38` (satisfies `^8.3`) and SAPI
  `CGI/FastCGI`; it reported `fileinfo`, `gd`, `pdo`, `pdo_mysql`, `zlib`, and
  `iconv` enabled, PDO driver `mysql`, and GD JPEG, PNG, and WebP support.
  This is hPanel evidence only, not a probe executed under the staging HTTPS
  path. No application-level GD function test or database connection ran.
- hPanel reportedly lists `/fintrack` as password-protected. This does not
  verify effective protection for a newly created PHP file on the staging
  subdomain or an alternate route.
- No T165 PHP probe was created or run; the runbook's temporary probe
  procedure has not yet been exercised.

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

### Remaining T165 checks and evidence gaps

| Check | Result |
|---|---|
| Effective PHP version/SAPI and all Composer platform requirements on the staging HTTPS request | **NOT RUN**; hPanel values are not probe evidence |
| PDO `mysql` driver on the effective web request | **NOT RUN**; hPanel only |
| Required GD functions (`imagecreatefromstring`, `getimagesizefromstring`, `imagejpeg`, `imagepng`, `imagewebp`, `imagealphablending`, `imagesavealpha`, `imagedestroy`) | **NOT RUN** |
| Environment injection (presence only; values not exposed) | **NOT RUN** |
| Private sibling readability | **NOT RUN** |
| Private storage resolves outside all public roots | **NOT RUN** |
| Unauthenticated access denied for an actual probe path; authenticated response executes rather than serving source or cache | **NOT VERIFIED** |
| PHP probe protection and response disposition on the confirmed apex `/fintrack/` route | **NOT VERIFIED**; route mapping is operator-confirmed, but no PHP probe ran |
| Temporary probe cleanup and absence verification | **NOT APPLICABLE**; no probe was created |

No runtime requirement was observed failing. T165 remains incomplete due to
the missing effective-web-request evidence and unverified probe-path
protection; T166-T169 remain pending.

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

The existing access gate remained in place on both staging routes. With
operator authentication, `/login` reaches the application but returns its
generic JSON error because
settings, a database schema, and migrations are not configured/applied.
Therefore the staging file cutover passed, while application readiness remains
pending. T165-T169 checkbox states are unchanged.

### Known follow-ups before the next release

- `public/index.php` hardcodes `releases/e546b93f`, which breaks local runs;
  resolve the app root from an environment setting with `dirname(__DIR__)` as
  the fallback.
- Packaging must run `composer dump-autoload`; `autoload-dev` remains PSR-4.
  Check whether lowercase `src/` directory names break PSR-4 resolution on
  Linux for `main`.
- `cutover-v3.sh` must preserve `public_html/fintrack/.user.ini`, and the
  public `.htaccess` should deny serving `.user.ini`.
- Packaging must refuse uncommitted tracked changes and name each release
  after its exact commit.
- Change the staging database password before configuring application
  settings.
