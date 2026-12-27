# Verified local setup

## Verified

- PHP 8.3.36 at `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe`
- MySQL loopback test targets on `127.0.0.1:3306`
- PHPUnit 11.5 and repository PHPUnit configuration
- Server-rendered PHP with plain CSS and vanilla JavaScript

## Required

- `pdo_mysql`, `fileinfo`, `gd`, and `zlib`
- DML-only test accounts and isolated test schemas
- Private profile-photo storage outside the web root
- Environment-specific database and profile configuration

Secrets must come from environment variables or protected local credential
files. Do not place passwords or real financial data in source or fixtures.
Hostinger PHP, MySQL, extensions, resource limits, storage, and SSH/deploy
capabilities remain unverified until staging preflight.
