# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [3.0.0] - 2026-11-30

### Upgrading

If the project published the config file, republish it. The defaults changed,
and a stale `config/database-backup.php` overrides the package's own, so none
of the fixes below take effect until you do:

```bash
php artisan vendor:publish --tag=database-backup-config --force
php artisan config:clear
```

Projects that never published the config need no action.

Backups are now gzip-compressed by default and named `.sql.gz`, which needs
`gzip` and `bash` on the server's `PATH`. Set `storage.compress` to `false` to
keep writing plain `.sql` files. A published config without the key
compresses too.

### Fixed

- Empty and truncated dumps no longer pass as successful backups. After the
  dump client exits, the file must exist, be non-empty and end with the
  `-- Dump completed` line. Otherwise it is deleted and `BackupFailed` fires.
  Previously only the exit code was checked, so a 0 KB file could be reported
  as a successful backup and uploaded.
- Drive cleanup only deletes the package's own backups, files named
  `{prefix}_{date}.sql` or `{prefix}_{date}.sql.gz`, the same rule as the local
  cleanup. It used to delete every file in the Drive folder older than the
  retention window.
- Drive uploads are sent as `application/gzip` for `.sql.gz` and
  `application/sql` for `.sql`, instead of `application/zip` for everything.
- A database password containing `#` no longer breaks every backup. The
  credentials file wrote values unquoted, and MySQL and MariaDB read `#` in an
  option file as the start of a comment, so the password was cut short and the
  dump failed with `1045 Access denied (using password: YES)`, leaving no
  backup. `user`, `password`, `host` and `ssl-ca` are now written in double
  quotes with `\` and `"` escaped.
- The dump client no longer needs `MYSQL_SSL_MODE=REQUIRED` in the project's
  `.env`. SSL options are always written to the credentials file, and without a
  CA certificate the dump asks for an encrypted connection without verifying it.
  Previously nothing was emitted unless `ssl_mode` was set, so a server that
  forces TLS failed with `"TLS/SSL error: Certificate verification failure"`.
- The dump dialect and binary are auto-detected instead of requiring
  `DB_BACKUP_DUMP_CLIENT=mariadb`. When `mariadb-dump` is on the `PATH` the
  package calls it and emits MariaDB SSL options, which also silences
  `mysqldump: Deprecated program name`. Setting `dump_binary` to a path
  containing `mariadb` picks the MariaDB dialect too.
- `VERIFY_CA` and `VERIFY_IDENTITY` now fail with an explicit error when no CA
  certificate is configured. They used to silently downgrade to an unverified
  connection.
- A failed dump no longer leaves a 0-byte `.sql` file behind. The shell creates
  the file through the `>` redirect before the dump client exits, so every
  failed run left one on the disk until the retention window expired.
- Every backup run on PHP 8.5 printed two deprecation notices for
  `PDO::MYSQL_ATTR_SSL_CA` and `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT`. The
  `Pdo\Mysql` class those moved to exists on PHP 8.4 too, so the package now
  reads the attributes from there.

### Changed

- `database.dump_client` defaults to `null` (auto-detect) instead of `'mysql'`.
  Set it to `'mysql'` or `'mariadb'` only to override the detection.
- `Services\DumpRunner` renamed to `Services\DumpService`, so every class in
  `src/Services` carries the same suffix.

### Added

- `storage.compress` config key, `true` by default. The dump is streamed
  through `gzip` under `bash -c 'set -o pipefail; ...'`, so no uncompressed copy
  is written to the disk and a failing dump client still fails the backup.
  Without `gzip` or `bash` on the `PATH` the backup fails with an error naming
  the missing binary.
- Cleanup deletes `.sql.gz` backups alongside the older `.sql` ones, on the
  local disk and on Drive.
- `LocatesBinaries` contract with a `BinaryService` implementation, so `PATH`
  lookups can be faked in tests.
- `FakeDumpService` writes the empty file a failing shell redirect leaves, so
  tests cover the failure path the way the shell behaves.

## [2.0.0] - 2026-08-25

### Security

- The credentials file handed to the dump client is now created with owner-only
  permissions (`0600`) before the database password is written to it. It used to
  be written with the default umask, leaving the password readable by any other
  user on the machine.
- The credentials file is deleted in a `finally` block, so the password no longer
  survives on disk when the dump throws.
- Each run writes to a uniquely named credentials file, so concurrent backups can
  no longer overwrite each other's credentials.

### Fixed

- Cleanup now dates backups from the filename the package generated, falling back
  to the modified time. It previously used `ctime`, which changes on `chmod`,
  `chown` and moves, so retention silently stopped deleting anything once the
  files were touched by anything else.
- Cleanup only deletes files matching the package's own `{prefix}_{date}.sql`
  pattern, instead of everything in the directory.
- `use_both_disks` now works when `storage.disk` is `local`. It previously looked
  for the Drive credentials on whichever disk `storage.disk` named, so the upload
  always failed unless that disk was already the Google one.

### Added

- `storage.google_disk` config key naming the disk that holds the Drive
  credentials. Defaults to `google`, so existing setups are unaffected.
- Full test suite: 72 tests with 100% code coverage and 100% type coverage.
- PHPStan (Larastan) at level `max`, Rector, Laravel Pint and a GitHub Actions
  matrix over PHP 8.4 / 8.5 and lowest / highest dependencies.
- `RunsDumps` contract with a `DumpRunner` implementation, so the shell call can
  be replaced in tests.
- `LICENSE.md`, `CHANGELOG.md`, `.editorconfig`, `.gitattributes` and Dependabot.

### Changed

- Require PHP 8.4 and Laravel 13.
- Depend on individual `illuminate/*` components instead of `laravel/framework`,
  so the package no longer dictates a framework version to the application.
- Set `minimum-stability` to `stable`.
- The package config is merged in `register()` rather than `boot()`, so it is
  available outside the console too.
- Replaced the `configName` container binding with a class constant.

### Removed

- Unreachable `default` branches in the driver `match` statements. `getDriver()`
  already rejects unknown drivers before those branches can run.
- The `Dispatchable`, `InteractsWithSockets` and `SerializesModels` traits on the
  events, along with their unused `broadcastOn()` methods.
