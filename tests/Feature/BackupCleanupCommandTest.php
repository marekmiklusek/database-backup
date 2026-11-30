<?php

declare(strict_types=1);

use Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;

beforeEach(function (): void {
    config()->set('database-backup.storage.disk', 'local');
    config()->set('database-backup.storage.directory', testDirectory('cleanup-backups'));
    config()->set('database-backup.storage.filename.prefix', 'testing');
    config()->set('database-backup.storage.filename.date_format', 'Y-m-d_H-i-s');
    config()->set('database-backup.cleanup.days_to_keep', 14);

    File::deleteDirectory(backupDir());
});

afterEach(function (): void {
    File::deleteDirectory(backupDir());
});

function configString(string $key): string
{
    $value = config($key);

    return is_scalar($value) ? (string) $value : '';
}

function backupDir(): string
{
    return configString('filesystems.disks.local.root').'/'.configString('database-backup.storage.directory');
}

function runCleanup(TestCase $test): PendingCommand
{
    $command = $test->artisan('db-backup:cleanup');

    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Expected artisan() to return a PendingCommand.');
    }

    return $command;
}

function makeBackup(int $ageInDays, string $extension = '.sql'): string
{
    $prefix = configString('database-backup.storage.filename.prefix');
    $stamp = now()->subDays($ageInDays)->format(configString('database-backup.storage.filename.date_format'));

    File::ensureDirectoryExists(backupDir());
    $path = backupDir()."/{$prefix}_{$stamp}{$extension}";
    File::put($path, '-- dump');

    return $path;
}

it('keeps backups newer than the retention window', function (): void {
    $fresh = makeBackup(2);

    runCleanup($this)->assertSuccessful();

    expect(File::exists($fresh))->toBeTrue();
});

it('deletes backups older than the retention window', function (): void {
    $old = makeBackup(400);

    runCleanup($this)->assertSuccessful();

    expect(File::exists($old))->toBeFalse();
});

it('skips cleanup entirely when days_to_keep is zero', function (): void {
    config()->set('database-backup.cleanup.days_to_keep', 0);
    $old = makeBackup(400);

    runCleanup($this)->assertSuccessful();

    expect(File::exists($old))->toBeTrue();
});

it('fails when the backup directory does not exist', function (): void {
    File::deleteDirectory(backupDir());

    runCleanup($this)->assertFailed();
});

it('leaves files it did not create alone', function (): void {
    File::ensureDirectoryExists(backupDir());
    $foreign = backupDir().'/notes.txt';
    $otherTool = backupDir().'/someone_elses_2020-01-01.sql';
    File::put($foreign, 'keep me');
    File::put($otherTool, '-- not ours');

    runCleanup($this)->assertSuccessful();

    expect(File::exists($foreign))->toBeTrue()
        ->and(File::exists($otherTool))->toBeTrue();
});

it('falls back to the modified time when the filename has no parsable date', function (): void {
    File::ensureDirectoryExists(backupDir());
    $path = backupDir().'/testing_not-a-date.sql';
    File::put($path, '-- dump');
    touch($path, now()->subDays(400)->getTimestamp());

    runCleanup($this)->assertSuccessful();

    expect(File::exists($path))->toBeFalse();
});

it('deletes old backups of both extensions', function (string $extension): void {
    $old = makeBackup(400, $extension);

    runCleanup($this)->assertSuccessful();

    expect(File::exists($old))->toBeFalse();
})->with(['compressed' => '.sql.gz', 'uncompressed' => '.sql']);

it('keeps fresh backups of both extensions', function (string $extension): void {
    $fresh = makeBackup(2, $extension);

    runCleanup($this)->assertSuccessful();

    expect(File::exists($fresh))->toBeTrue();
})->with(['compressed' => '.sql.gz', 'uncompressed' => '.sql']);

it('dates a compressed backup from its filename rather than its modified time', function (): void {
    $fresh = makeBackup(2, '.sql.gz');
    touch($fresh, now()->subDays(400)->getTimestamp());

    runCleanup($this)->assertSuccessful();

    expect(File::exists($fresh))->toBeTrue();
});

it('removes old uncompressed backups left over next to compressed ones', function (): void {
    $oldUncompressed = makeBackup(400);
    $oldCompressed = makeBackup(300, '.sql.gz');
    $freshCompressed = makeBackup(1, '.sql.gz');

    runCleanup($this)->assertSuccessful();

    expect(File::exists($oldUncompressed))->toBeFalse()
        ->and(File::exists($oldCompressed))->toBeFalse()
        ->and(File::exists($freshCompressed))->toBeTrue();
});

it('leaves gzip files that are not its backups alone', function (): void {
    File::ensureDirectoryExists(backupDir());
    $foreign = backupDir().'/testing_2020-01-01_00-00-00.tar.gz';
    File::put($foreign, 'keep me');
    touch($foreign, now()->subDays(400)->getTimestamp());

    runCleanup($this)->assertSuccessful();

    expect(File::exists($foreign))->toBeTrue();
});
