<p align="center">
  <img src="art/banner.svg" alt="Laravel Database Backup" width="100%">
</p>

<p align="center">
  <a href="https://github.com/marekmiklusek/database-backup/actions"><img src="https://github.com/marekmiklusek/database-backup/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="https://packagist.org/packages/marekmiklusek/database-backup"><img src="https://img.shields.io/packagist/v/marekmiklusek/database-backup.svg" alt="Latest Stable Version"></a>
  <a href="https://packagist.org/packages/marekmiklusek/database-backup"><img src="https://img.shields.io/packagist/dt/marekmiklusek/database-backup.svg" alt="Downloads"></a>
  <a href="https://github.com/marekmiklusek/database-backup/blob/main/LICENSE.md"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License"></a>
</p>

Automated MySQL and MariaDB backups for Laravel. Dumps go to the local disk, to Google Drive, or to both, and old backups are cleaned up on a retention schedule you set.

## Features
- Simple and automated MySQL database backups
- Multiple storage options:
  - Local storage
  - Google Drive integration
  - Simultaneous backup to multiple locations
- Command-line interface for easy management
- Automatic cleanup of old backups
- Customizable backup settings
- Minimal configuration required
- Fully tested: 100% code coverage and 100% type coverage

## System Requirements
Ensure your system meets the minimum version requirements before installing this package.
- PHP 8.4+
- Laravel 13+

The package depends on individual `illuminate/*` components rather than the full
framework, so it never dictates which Laravel version your application runs.

## Installation

### Step 1: Install the Package
```bash
composer require marekmiklusek/database-backup
```

### Step 2: Publish Configuration
```bash
php artisan vendor:publish --tag=database-backup-config
```

### Upgrading

A published `config/database-backup.php` overrides the package's own, so a
config file from an older version keeps its old defaults and the package
behaves as if nothing changed. After upgrading, republish it:

```bash
php artisan vendor:publish --tag=database-backup-config --force
php artisan config:clear
```

Projects that never published the config need no action.

## Storage Configuration
Backups are stored locally by default using the `local` disk.

```php
// config/database-backup.php
'storage' => [
    'disk' => 'local',              // 'local' or your Google Drive disk name
    'google_disk' => 'google',      // which filesystems disk holds the Drive credentials
    'use_both_disks' => false,      // keep a local copy and upload to Drive
    'compress' => true,             // stream the dump through gzip into a .sql.gz file
    'directory' => 'database-backups',
    'filename' => [
        'prefix' => env('DB_DATABASE', 'laravel'),
        'date_format' => 'Y-m-d_H-i-s',
    ],
],
```

With `use_both_disks` set to `true`, each backup is written locally **and**
uploaded to Drive. With it `false`, the backup goes to whichever disk `disk`
names, and a Drive upload removes the local copy afterwards.

Backups are named `{prefix}_{date}.sql.gz`, for example `shop_2026-08-25_14-30-00.sql.gz`,
or `{prefix}_{date}.sql` with compression turned off. Cleanup deletes files matching
either pattern, so plain `.sql` backups from before compression age out on the same
schedule, and anything else you keep in the directory or the Drive folder is left
alone.

### Compression

With `compress` set to `true` (the default) the dump is piped straight into
`gzip`, so an uncompressed copy never touches the disk:

```bash
bash -c 'set -o pipefail; mysqldump --defaults-extra-file="..." shop | gzip > "shop_....sql.gz"'
```

SQL dumps usually shrink to a fraction of their size. `pipefail` makes the run
fail when the dump client fails, instead of reporting the exit code of `gzip`.

Compression needs `gzip` and `bash` on the `PATH`. When either is missing the
backup fails with an error naming the binary and fires `BackupFailed`. Set
`compress` to `false` to write plain `.sql` files without them.

A published config without the `compress` key compresses too.

### Dump Validation

A dump only counts as a backup when it is complete. After the dump client
exits, the package checks that the file exists, is not empty, and that its
last line starts with `-- Dump completed`, which `mysqldump` and `mariadb-dump`
write only after the whole database is out. Compressed dumps are read through
`gzip -cd | tail -n 1`, so a truncated or corrupt archive fails the check too.

When the check fails, the file is deleted, nothing is uploaded and
`BackupFailed` fires, the same as when the dump client exits with an error.
Dumps made with `--skip-comments` or `--compact` carry no such line, so the
package does not support them.

### Restoring a Backup

```bash
# compressed
gunzip < shop_2026-08-25_14-30-00.sql.gz | mysql -u root -p shop

# uncompressed
mysql -u root -p shop < shop_2026-08-25_14-30-00.sql
```

On MariaDB use `mariadb` in place of `mysql`.

## Usage

### Run a Backup
To create a new backup, run the following Artisan command:
```bash
php artisan db-backup:run
```

### Clean Up Old Backups
- By default, old backups are **automatically cleaned up** after each backup.  
- Backups older than **14 days** are automatically deleted to free up space.  
- This retention period is **configurable**, allowing you to adjust how long backups are kept based on your needs.

#### Disabling Automatic Cleanup
If you want to **disable automatic cleanup**, you can set the `automatic` option to `false` in the configuration file:
```php
// config/database-backup.php
'cleanup' => [
   'automatic' => false,
],
```

If you prefer to manually clean up old backups, you can run the following Artisan command:
```bash
php artisan db-backup:cleanup
```

## TLS/SSL Connections

**No configuration needed.** The package always asks the dump client for an encrypted connection and skips certificate verification, so a server that forces TLS works out of the box.

It picks the dump client itself too: if `mariadb-dump` is on the `PATH` it uses that binary and the MariaDB SSL syntax, otherwise `mysqldump` and `ssl-mode`.

**Verified connection (recommended when you have the CA certificate):**

```env
MYSQL_ATTR_SSL_CA=/path/to/ca-cert.pem
MYSQL_SSL_MODE=VERIFY_CA
```

`VERIFY_CA` and `VERIFY_IDENTITY` require `MYSQL_ATTR_SSL_CA`; without it the backup fails with a clear error instead of silently connecting unverified.

**Overrides**, only if auto-detection guesses wrong:

```env
# force the dialect: 'mysql' or 'mariadb'
DB_BACKUP_DUMP_CLIENT=mariadb

# force the binary
DB_BACKUP_DUMP_BINARY=/usr/bin/mariadb-dump
```

After changing `.env`, clear the config cache:

```bash
php artisan config:clear
```

## Google Drive Integration

### Step 1: Configure Google Drive
Add the following configuration to `config/filesystems.php`:
```php
'google' => [  // Can be renamed to your preferred disk name
    'driver' => 'google',
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'refresh_token' => env('GOOGLE_REFRESH_TOKEN'),
    'folder_id' => env('GOOGLE_FOLDER_ID'),
]
```
NOTE: you can customize the disk name (e.g., `google_db_backup` instead of `google`).

If you rename the disk, point the package at it in `config/database-backup.php`:

```php
'storage' => [
    'google_disk' => 'google_db_backup',
],
```

`google_disk` is what the package reads when uploading to Drive, so `storage.disk`
can stay `local` while `use_both_disks` is on.

### Step 2: Environment Variables
Add these variables to your `.env` file:
```env
GOOGLE_CLIENT_ID=your_client_id
GOOGLE_CLIENT_SECRET=your_client_secret
GOOGLE_REFRESH_TOKEN=your_refresh_token
GOOGLE_FOLDER_ID=your_folder_id
```

## Google Drive API Setup Guide

This guide will walk you through setting up Google Drive API credentials and obtaining the necessary tokens for integration with your Laravel application.

### Step 1: Create Google Cloud Project
1. Visit [Google Cloud Console](https://console.cloud.google.com)
2. Click "Select a project" → "New Project"
3. Enter a project name and click "CREATE"
4. Wait for the project to be created and select it

### Step 2: Enable Google Drive API
1. In the left sidebar, navigate to "APIs & Services" → "Library"
2. Search for "Google Drive API"
3. Click on "Google Drive API"
4. Click "ENABLE"

### Step 3: Configure OAuth Consent Screen
1. Go to "APIs & Services" → "OAuth consent screen"
2. Select "External" user type and click "CREATE"
3. Fill in the required information:
   - App name
   - User support email
   - Developer contact information
4. Click "SAVE AND CONTINUE"
5. Skip scopes screen by clicking "SAVE AND CONTINUE"
6. Add test users (your email) if in testing mode
7. Click "SAVE AND CONTINUE"

### Step 4: Create Credentials
For Web Application:
1. Go to "APIs & Services" → "Credentials"
2. Click "+ CREATE CREDENTIALS" → "OAuth client ID"
3. Select "Web application" as application type
4. Enter a name for your client
5. Under "Authorized redirect URIs" add:
   ```
   https://developers.google.com/oauthplayground
   ```
6. Click "CREATE"
7. A popup will show your Client ID and Client Secret
8. Add them to your `.env` file as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`

For Desktop Application:
1. Go to "APIs & Services" → "Credentials"
2. Click "+ CREATE CREDENTIALS" → "OAuth client ID"
3. Select "Desktop app" as application type
4. Enter a name for your client
6. Click "CREATE"
7. A popup will show your Client ID and Client Secret
8. Add them to your `.env` file as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`

### Step 5: Get Refresh Token
For Web Application:
1. Go to [Google OAuth Playground](https://developers.google.com/oauthplayground/)
2. Click the gear icon (⚙️) in the top right corner
3. Check "Use your own OAuth credentials"
4. Enter your:
   - OAuth Client ID
   - OAuth Client Secret
5. Click "Close"
6. In the left sidebar, find "Drive API v3"
7. Select `https://www.googleapis.com/auth/drive.file`
8. Click "Authorize APIs"
9. Log in with your Google account and accept permissions
10. Click "Exchange authorization code for tokens"
11. Copy the refresh token from the response and add it to your `.env` file as `GOOGLE_REFRESH_TOKEN`

For Desktop Application:
1. Open the following URL in your web browser (replace `YOUR_CLIENT_ID` with your actual client ID):
   https://accounts.google.com/o/oauth2/auth?client_id=YOUR_CLIENT_ID&redirect_uri=urn:ietf:wg:oauth:2.0:oob&response_type=code&scope=https://www.googleapis.com/auth/drive.file&access_type=offline&prompt=consent
   -  Using the scope `https://www.googleapis.com/auth/drive.file` allows your application to view 
      and manage Google Drive files and folders that were opened or created by the app
2. Sign in with your Google account and grant access to the requested permissions
3. Google will display an **authorization code** on the screen. Copy this code
4. In your terminal run the following `curl` command, to exchange the authorization code for tokens
   (replace YOUR_AUTHORIZATION_CODE, YOUR_CLIENT_ID, and YOUR_CLIENT_SECRET with the actual values):
   ```bash
   curl --request POST \
      --url https://oauth2.googleapis.com/token \
      --header 'Content-Type: application/x-www-form-urlencoded' \
      --data 'code=YOUR_AUTHORIZATION_CODE&client_id=YOUR_CLIENT_ID&client_secret=YOUR_CLIENT_SECRET&redirect_uri=urn:ietf:wg:oauth:2.0:oob&grant_type=authorization_code'
   ```
5. The response will include a refresh token. Copy it and store it in your `.env` file as `GOOGLE_REFRESH_TOKEN`

### Step 6: Get Google Drive Folder ID
1. Go to [Google Drive](https://drive.google.com)
2. Create a new folder or select an existing one for backups
3. Open the folder
4. Copy the folder ID from the URL
   - The URL will look like: `https://drive.google.com/drive/folders/1A2B3C4D5E6F7...`
   - The folder ID is the string after `/folders/`
5. Add this folder ID to your `.env` file as `GOOGLE_FOLDER_ID`


## Email Notifications

The package can email you when a backup or cleanup finishes. All four events are
off by default:

```php
// config/database-backup.php
'notifications' => [
    'mail' => [
        'to' => 'ops@example.com',
        'from' => [
            'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
            'name' => env('MAIL_FROM_NAME', 'Example'),
        ],
    ],

    'events' => [
        'backup_successful' => false,
        'backup_failed' => false,
        'cleanup_successful' => false,
        'cleanup_failed' => false,
    ],
],
```

Set the ones you want to `true` and make sure your `MAIL_*` settings are
configured. Failure notifications include the error message.

## Events

This package emits the following events that you can listen to in your application:

- `MarekMiklusek\DatabaseBackup\Events\BackupCreated`

Triggered when a database backup is successfully created.

- `MarekMiklusek\DatabaseBackup\Events\BackupFailed`

Triggered when a database backup fails.

## Common Issues

1. **Redirect URI Mismatch**: Make sure you've added the exact OAuth Playground URL to authorized redirect URIs
2. **Invalid Credentials**: Double-check all IDs and tokens are copied correctly
3. **Token Expiration**: Refresh tokens don't expire unless revoked, but if you create new credentials, you'll need a new refresh token
4. **Permission Issues**: Ensure the Google Drive API is enabled and the correct scope is selected

## Security Notes

- Keep all credentials secure and never commit them to version control
- Use environment variables for all sensitive information
- Consider implementing credential rotation for production environments

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
