# Verified Hostinger staging facts

Captured 2026-12-31 07:00 UTC by a read-only host-facts script. This file
contains runtime and configuration facts only; it does not contain passwords,
password hashes, or other secret values. PHP ini values below are from the CLI
view. The effective web SAPI may differ and is unverified unless stated.

## OS and shell

- OS: CloudLinux (LVE kernel `4.18.0-553 el8`); LiteSpeed web server.
- Bash `4.4.20`; umask `0022`; `/dev/fd` absent; `/proc/self` present.
- Available tools: `curl`, `git`, `tar`, `gzip`, `unzip`, `sha256sum`,
  `base64`, `awk`, `sed`, `find`, `mysql`/`mariadb` client, `mysqldump`,
  `composer`, `wget`, `rsync`, `flock`, and `timeout`.
- Open-file limit: 8192. `nproc`: 64 (shared).

## PHP

- PHP `8.3.38` NTS at `/opt/alt/php83`. PHP 8.4 and 8.5 are also available
  on the host.
- Loaded modules: `bcmath`, `bz2`, `calendar`, `Core`, `ctype`, `curl`,
  `date`, `dom`, `exif`, `fileinfo`, `filter`, `ftp`, `gd`, `gettext`, `gmp`,
  `hash`, `iconv`, `igbinary`, `imagick`, `imap`, `intl`, `json`, `libxml`,
  `mbstring`, `monarxprotect`, `msgpack`, `mysqli`, `mysqlnd`, `openssl`,
  `pcntl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `Phar`, `posix`,
  `random`, `readline`, `redis`, `Reflection`, `session`, `shmop`,
  `SimpleXML`, `soap`, `sockets`, `SPL`, `sqlite3`, `standard`, `sysvmsg`,
  `sysvsem`, `sysvshm`, `tidy`, `timezonedb`, `tokenizer`, `xml`, `xmlreader`,
  `xmlrpc`, `xmlwriter`, `xsl`, `Zend OPcache`, `zip`, and `zlib`.
- Not loaded: `sodium`, `apcu`.
- `password_hash` with `ARGON2ID` is available.
- ICU `71.1`; GD `2.3.3` with WebP, JPEG, and PNG; OpenSSL `1.1.1w`.

## PHP ini (CLI view; web SAPI is unverified and may differ)

- Limits: `memory_limit=512M`; `max_execution_time=0` (CLI);
  `max_input_vars=5000`; `post_max_size=256M`;
  `upload_max_filesize=256M`; `max_file_uploads=20`.
- Locale and output: `date.timezone=UTC`; `default_charset=UTF-8`;
  `output_buffering=0`; `serialize_precision=-1`; `precision=14`;
  `pcre.jit=0`.
- Errors: `display_errors=1` (CLI); `error_reporting=22527`; `log_errors=1`.
- Sessions: `session.save_handler=files`; `gc_maxlifetime=1440`;
  `gc_probability/gc_divisor=1/1000`; `use_strict_mode=0`;
  `cookie_secure=0`; `cookie_httponly` empty; `cookie_samesite` empty;
  `use_only_cookies=1`; `sid_length=26`; name `PHPSESSID`.
- OPcache: enabled; CLI disabled; timestamp validation enabled;
  `revalidate_freq=2`; memory `128`; tracing JIT;
  `realpath_cache_size=4096K`.
- Security-related: `allow_url_fopen=1`; `expose_php=1`;
  `open_basedir`, `disable_functions`, and `disable_classes` are empty.

## Staging web configuration and layout

- `.user.ini` sets `auto_prepend_file` to the private `config/env.php`.
  `.htaccess` repeats the setting in a `<IfModule LiteSpeed>` `php_value`
  block.
- The exact active `.htaccess` is documented in [deployment.md](deployment.md).
  It contains the hPanel Basic Auth block, the no-store block, the
  front-controller rewrite, and a `<Files .user.ini>` deny rule.
- Public layout under `public_html/fintrack/`: `assets/`, `index.php`,
  `.htaccess`, `.htpasswd`, `.user.ini`, and `staging-check.html`.
- The private folder `fintrack-staging-private/` is next to `public_html/`
  and has mode `0711`. It contains `config/`, `holding/`, `incoming/`,
  `releases/<sha8>/`, `storage/`, and cutover manifests. Private contents use
  modes `0700`/`0600`.

## MariaDB

- Version: `12.3.4-MariaDB-log`.
- `sql_mode`: `NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION` (not strict).
- Server, database, and all 36 tables use `utf8mb4` /
  `utf8mb4_unicode_ci`.
- `time_zone=SYSTEM` (UTC).
- InnoDB: `row_format=dynamic`; `innodb_strict_mode=0`; `file_per_table=1`.
- `lower_case_table_names=0`; `max_allowed_packet=1 GiB`;
  `explicit_defaults_for_timestamp=1`.
- `transaction_isolation=READ-COMMITTED`; `wait_timeout=20` seconds.
- Connections: `max_connections=2000`; `max_user_connections=50`.
- `group_concat_max_len=10485760`; `event_scheduler=OFF`;
  `log_bin_trust_function_creators=0`.
- Database user grants: `USAGE` with `MAX_USER_CONNECTIONS 50` and
  `MAX_STATEMENT_TIME 120` seconds, plus `ALL PRIVILEGES` on its own database
  only.

## Runtime implications

These are read-only findings from the local repository. No Hostinger request,
database connection, or hosted configuration change was made for this review.

### (a) Database connection settings

**Not handled in application code.** The connection config accepts
`DB_CHARSET` and puts it in the MySQL DSN, but does not choose a collation or
set `sql_mode`, `time_zone`, or transaction isolation:
[src/config/database.php:19](../src/config/database.php#L19),
[src/config/database.php:40](../src/config/database.php#L40). The shared
connection wrapper only sets PDO error mode, fetch mode, and emulated-prepare
behavior:
[src/persistence/Database.php:15](../src/persistence/Database.php#L15),
[src/persistence/Database.php:25](../src/persistence/Database.php#L25).
Therefore the host's non-strict SQL mode and other server/session defaults
remain in effect unless configured outside this code.

### (b) `display_errors`

**Not handled in application code.** No environment-specific
`display_errors=Off` override was found. The supplied CLI ini view has
`display_errors=1`; the effective web-SAPI value is unverified.

### (c) Session strict mode and cookie flags

**Set in application code, with a conditional Secure flag.**
`AuthMiddleware` sets `session.use_strict_mode=1` and
`session.use_only_cookies=1`, and configures `HttpOnly`, `SameSite=Lax`, and
`Secure` based on `$_SERVER['HTTPS']`:
[src/http/middleware/AuthMiddleware.php:22](../src/http/middleware/AuthMiddleware.php#L22),
[src/http/middleware/AuthMiddleware.php:25](../src/http/middleware/AuthMiddleware.php#L25).
Verify the HTTPS signal seen by the effective web SAPI behind Cloudflare and
LiteSpeed; the CLI ini defaults alone do not establish the web cookie flags.

### (d) `X-Powered-By`

**Not handled in application code.** No removal of `X-Powered-By` was found.
The supplied CLI ini view has `expose_php=1`; the web-SAPI setting and actual
response header are unverified.

### (e) CLI job behavior with 20-second idle and 120-second statement limits

**Not established; there is no reconnect or timeout handling in the job code.**
The repository's cleanup entry point is a one-shot CLI command that opens one
database connection and invokes the cleanup service:
[bin/purge-expired-payslips.php:50](../bin/purge-expired-payslips.php#L50),
[bin/purge-expired-payslips.php:54](../bin/purge-expired-payslips.php#L54).
The service selects candidates, then loops over them while performing file
operations and more repository calls on that same connection:
[src/domain/payslips/PayslipReviewService.php:292](../src/domain/payslips/PayslipReviewService.php#L292),
[src/domain/payslips/PayslipReviewRepository.php:379](../src/persistence/PayslipReviewRepository.php#L379).
If the connection is idle for longer than `wait_timeout=20` during external
work, the next query may fail. A statement exceeding the account's
`MAX_STATEMENT_TIME=120` may be interrupted. The job has no explicit
keepalive, reconnect, or retry handling to establish that it survives either
condition. No production seed/import CLI was found; the synthetic SQL seed is
a test fixture ([tests/fixtures/seeds/synthetic_seed.sql](../tests/fixtures/seeds/synthetic_seed.sql)).

### (f) `sodium_*` and `apcu_*`

**Not used in the application code found by repository search.** No
`sodium_*` or `apcu_*` call sites were found. Those extensions are also
reported as not loaded on this host.

### (g) ICU-dependent formats and tests

**Not handled by current application/test code.** No `IntlDateFormatter`,
`NumberFormatter`, or other ICU-based date/month formatting was found in
`src/` or `tests/`, and no tests were found that compare locale formatting
across ICU versions. Current report periods use explicit machine-oriented
date formats such as `Y-m-d` and `Y-m`:
[src/domain/reports/ReportPeriod.php:136](../src/domain/reports/ReportPeriod.php#L136),
[src/domain/reports/ReportPeriod.php:173](../src/domain/reports/ReportPeriod.php#L173).
The report-period tests cover date parsing and boundaries, not ICU
locale/month-name output:
[tests/unit/reports/ReportPeriodTest.php](../tests/unit/reports/ReportPeriodTest.php).

## How to re-capture

Re-run the read-only host-facts script before each production release and
update this file with the newly verified facts. Do not copy passwords,
password hashes, or other secret values into this document.
