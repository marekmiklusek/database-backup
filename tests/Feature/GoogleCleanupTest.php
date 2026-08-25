<?php

declare(strict_types=1);

use Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Illuminate\Support\Facades\Notification;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupFailedNotification;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupSuccessNotification;

beforeEach(function (): void {
    config()->set('database-backup.storage.disk', 'google');
    config()->set('database-backup.storage.google_disk', 'google');
    config()->set('database-backup.storage.use_both_disks', false);
    config()->set('database-backup.cleanup.days_to_keep', 14);
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
});

function driveCleanup(TestCase $test): PendingCommand
{
    $command = $test->artisan('db-backup:cleanup');

    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Expected artisan() to return a PendingCommand.');
    }

    return $command;
}
/**
 * @param  array<int, array{id: string, name: string, createdTime: string, modifiedTime: string}>  $files
 */
function fakeDrive(array $files): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response(['files' => $files]),
    ]);
}
/**
 * @return array{id: string, name: string, createdTime: string, modifiedTime: string}
 */
function driveFile(string $id, int $ageInDays): array
{
    $stamp = now()->subDays($ageInDays)->toIso8601String();

    return ['id' => $id, 'name' => "testing_{$id}.sql", 'createdTime' => $stamp, 'modifiedTime' => $stamp];
}

it('deletes Drive backups past the retention window', function (): void {
    fakeDrive([driveFile('old', 400)]);

    driveCleanup($this)->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE');
});

it('keeps Drive backups inside the retention window', function (): void {
    fakeDrive([driveFile('fresh', 1)]);

    driveCleanup($this)->assertSuccessful();

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'DELETE');
});

it('reports when Drive holds nothing to clean', function (): void {
    fakeDrive([]);

    driveCleanup($this)->assertSuccessful();
});

it('notifies when a cleanup succeeds', function (): void {
    Notification::fake();
    config()->set('database-backup.notifications.events.cleanup_successful', true);
    config()->set('database-backup.notifications.mail.to', 'ops@example.com');
    fakeDrive([]);

    driveCleanup($this)->assertSuccessful();

    Notification::assertSentOnDemand(CleanupSuccessNotification::class);
});

it('notifies when a cleanup fails', function (): void {
    Notification::fake();
    config()->set('database-backup.notifications.events.cleanup_failed', true);
    config()->set('database-backup.notifications.mail.to', 'ops@example.com');
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response('boom', 500),
    ]);

    driveCleanup($this)->assertFailed();

    Notification::assertSentOnDemand(CleanupFailedNotification::class);
});

it('fails when the configured disk is not supported', function (): void {
    config()->set('database-backup.storage.disk', 'sftp');
    config()->set('filesystems.disks.sftp', ['driver' => 'sftp']);

    driveCleanup($this)->assertFailed();
});

it('cleans both disks when configured to use them together', function (): void {
    config()->set('database-backup.storage.disk', 'local');
    config()->set('database-backup.storage.use_both_disks', true);
    config()->set('database-backup.storage.directory', testDirectory('both-disks-backups'));
    config()->set('database-backup.storage.filename.prefix', 'testing');
    config()->set('database-backup.storage.filename.date_format', 'Y-m-d_H-i-s');

    $root = config('filesystems.disks.local.root');
    $directory = config('database-backup.storage.directory');
    $dir = (is_scalar($root) ? (string) $root : '').'/'.(is_scalar($directory) ? (string) $directory : '');
    File::ensureDirectoryExists($dir);

    fakeDrive([driveFile('old', 400)]);

    driveCleanup($this)->assertSuccessful();

    File::deleteDirectory($dir);
});
