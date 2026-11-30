<?php

declare(strict_types=1);

use Tests\TestCase;
use Tests\Fakes\FakeDumpService;
use Tests\Fakes\FakeBinaryService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\PendingCommand;
use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;
use MarekMiklusek\DatabaseBackup\Events\BackupFailed;
use MarekMiklusek\DatabaseBackup\Events\BackupCreated;
use MarekMiklusek\DatabaseBackup\Contracts\LocatesBinaries;

beforeEach(function (): void {
    Event::fake([BackupCreated::class, BackupFailed::class]);

    config()->set('database.connections.mysql', [
        'username' => 'dbuser',
        'password' => 'secret',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'shop',
    ]);
    config()->set('database-backup.storage.disk', 'local');
    config()->set('database-backup.storage.directory', testDirectory('run-backups'));
    config()->set('database-backup.storage.use_both_disks', false);
    config()->set('database-backup.storage.filename.prefix', 'testing');
    config()->set('database-backup.storage.filename.date_format', 'Y-m-d_H-i-s');
    config()->set('database-backup.cleanup.automatic', false);

    fakeBinaries(['bash', 'gzip']);

    File::deleteDirectory(runDir());
});

afterEach(function (): void {
    File::deleteDirectory(runDir());
});

function runDir(): string
{
    $root = config('filesystems.disks.local.root');
    $dir = config('database-backup.storage.directory');

    return (is_scalar($root) ? (string) $root : '').'/'.(is_scalar($dir) ? (string) $dir : '');
}

function runBackup(TestCase $test): PendingCommand
{
    $command = $test->artisan('db-backup:run');

    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Expected artisan() to return a PendingCommand.');
    }

    return $command;
}

function credentialsPathFrom(string $command): string
{
    if (preg_match('/--defaults-extra-file="([^"]+)"/', $command, $matches) !== 1) {
        throw new RuntimeException('The dump command carried no credentials file.');
    }

    return $matches[1];
}

function dumpPathFrom(string $command): string
{
    if (preg_match('/> "([^"]+)"/', $command, $matches) !== 1) {
        throw new RuntimeException('The dump command carried no output path.');
    }

    return $matches[1];
}

function fakeDumps(FakeDumpService $runner): void
{
    app()->instance(RunsDumps::class, $runner);
}

/**
 * @param  array<int, string>  $binariesOnPath
 */
function fakeBinaries(array $binariesOnPath): void
{
    app()->instance(LocatesBinaries::class, new FakeBinaryService($binariesOnPath));
}

it('writes a dump to the local disk', function (): void {
    fakeDumps(new FakeDumpService);

    runBackup($this)->assertSuccessful();

    expect(File::files(runDir()))->toHaveCount(1);
});

it('announces a successful backup', function (): void {
    fakeDumps(new FakeDumpService);

    runBackup($this)->assertSuccessful();

    Event::assertDispatched(BackupCreated::class);
});

it('passes the credentials file and target database to the dump client', function (): void {
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->assertSuccessful();

    expect($runner->commands[0])
        ->toContain('--defaults-extra-file=')
        ->toContain('shop');
});

it('removes the credentials file once the dump finishes', function (): void {
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->assertSuccessful();

    expect(File::exists(credentialsPathFrom($runner->commands[0])))->toBeFalse();
});

it('fails when the dump client reports an error', function (): void {
    fakeDumps(new FakeDumpService(code: 2, output: ['Access denied']));

    runBackup($this)->assertFailed();

    Event::assertDispatched(BackupFailed::class);
});

it('removes the half-written dump when the dump client fails', function (): void {
    $runner = new FakeDumpService(code: 2);
    fakeDumps($runner);

    runBackup($this)->assertFailed();

    expect(File::exists(dumpPathFrom($runner->commands[0])))->toBeFalse();
});

it('removes the credentials file even when the dump fails', function (): void {
    $runner = new FakeDumpService(code: 2);
    fakeDumps($runner);

    runBackup($this)->assertFailed();

    expect(File::exists(credentialsPathFrom($runner->commands[0])))->toBeFalse();
});

it('fails when the configured disk is unknown', function (): void {
    fakeDumps(new FakeDumpService);
    config()->set('database-backup.storage.disk', 'nope');

    runBackup($this)->assertFailed();
});

it('uploads to Google Drive and drops the local copy', function (): void {
    fakeDumps(new FakeDumpService);
    config()->set('database-backup.storage.disk', 'google');
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
        'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'file-1']),
    ]);

    runBackup($this)->assertSuccessful();

    expect(File::exists(runDir()))->toBeFalse();
});

it('keeps the local copy when both disks are in use', function (): void {
    fakeDumps(new FakeDumpService);
    config()->set('database-backup.storage.use_both_disks', true);
    config()->set('database-backup.storage.google_disk', 'google');
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
        'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'file-1']),
    ]);

    runBackup($this)->assertSuccessful();

    expect(File::files(runDir()))->toHaveCount(1);
});

it('runs cleanup afterwards when configured to', function (): void {
    fakeDumps(new FakeDumpService);
    config()->set('database-backup.cleanup.automatic', true);
    config()->set('database-backup.cleanup.days_to_keep', 14);

    runBackup($this)->assertSuccessful();

    expect(File::files(runDir()))->toHaveCount(1);
});

it('reports the local disk when nothing is uploaded', function (): void {
    fakeDumps(new FakeDumpService);

    runBackup($this)->expectsOutputToContain('local')->assertSuccessful();
});

it('fails when the automatic cleanup cannot run', function (): void {
    fakeDumps(new FakeDumpService);
    config()->set('database-backup.cleanup.automatic', true);
    config()->set('database-backup.cleanup.days_to_keep', 14);
    config()->set('database-backup.storage.disk', 'google');
    config()->set('database-backup.storage.google_disk', 'google');
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
        'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'file-1']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response('listing blew up', 500),
    ]);

    runBackup($this)->expectsOutputToContain('Automatic cleanup failed')->assertFailed();
});

it('names a compressed backup with the .sql.gz extension', function (): void {
    fakeDumps(new FakeDumpService);

    runBackup($this)->assertSuccessful();

    expect(File::files(runDir())[0]->getFilename())->toMatch('/^testing_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\.gz$/');
});

it('streams the dump straight into gzip under pipefail', function (): void {
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->assertSuccessful();

    expect($runner->commands[0])
        ->toStartWith("bash -c 'set -o pipefail; mysqldump --defaults-extra-file=\"")
        ->toContain(' shop | gzip > "')
        ->toEndWith(".sql.gz\"'");
});

it('checks the compressed dump ends with the completion marker', function (): void {
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->assertSuccessful();

    expect($runner->commands[1])->toBe(sprintf(
        "bash -c 'set -o pipefail; gzip -cd \"%s\" | tail -n 1'",
        dumpPathFrom($runner->commands[0]),
    ));
});

it('names an uncompressed backup with the .sql extension', function (): void {
    config()->set('database-backup.storage.compress', false);
    fakeDumps(new FakeDumpService);

    runBackup($this)->assertSuccessful();

    expect(File::files(runDir())[0]->getFilename())->toMatch('/^testing_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql$/');
});

it('redirects the dump to a plain file when compression is off', function (): void {
    config()->set('database-backup.storage.compress', false);
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->assertSuccessful();

    expect($runner->commands)->toHaveCount(1)
        ->and($runner->commands[0])
        ->toStartWith('mysqldump --defaults-extra-file="')
        ->toEndWith('shop > "'.dumpPathFrom($runner->commands[0]).'"')
        ->not->toContain('gzip')
        ->not->toContain('bash');
});

it('does not need gzip when compression is off', function (): void {
    config()->set('database-backup.storage.compress', false);
    fakeBinaries([]);
    fakeDumps(new FakeDumpService);

    runBackup($this)->assertSuccessful();
});

it('fails before dumping when gzip is not installed', function (): void {
    fakeBinaries(['bash']);
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->expectsOutputToContain('Binary [gzip] was not found')->assertFailed();

    Event::assertDispatched(BackupFailed::class);
    expect($runner->commands)->toBe([])
        ->and(File::files(runDir()))->toBe([]);
});

it('fails before dumping when bash is not installed', function (): void {
    fakeBinaries(['gzip']);
    $runner = new FakeDumpService;
    fakeDumps($runner);

    runBackup($this)->expectsOutputToContain('Binary [bash] was not found')->assertFailed();

    Event::assertDispatched(BackupFailed::class);
    expect($runner->commands)->toBe([]);
});

it('fails and removes an empty dump', function (bool $compresses): void {
    config()->set('database-backup.storage.compress', $compresses);
    $runner = new FakeDumpService(dumpContents: '');
    fakeDumps($runner);

    runBackup($this)->expectsOutputToContain('missing or empty')->assertFailed();

    Event::assertDispatched(BackupFailed::class);
    Event::assertNotDispatched(BackupCreated::class);
    expect(File::exists(dumpPathFrom($runner->commands[0])))->toBeFalse();
})->with(['compressed' => true, 'uncompressed' => false]);

it('fails and removes a dump without the completion marker', function (bool $compresses): void {
    config()->set('database-backup.storage.compress', $compresses);
    $runner = new FakeDumpService(dumpContents: "CREATE TABLE `orders` (`id` int);\nINSERT INTO `orders` VALUES (1),(2");
    fakeDumps($runner);

    runBackup($this)->expectsOutputToContain('-- Dump completed')->assertFailed();

    Event::assertDispatched(BackupFailed::class);
    Event::assertNotDispatched(BackupCreated::class);
    expect(File::exists(dumpPathFrom($runner->commands[0])))->toBeFalse();
})->with(['compressed' => true, 'uncompressed' => false]);

it('fails and removes a compressed dump gzip cannot read', function (): void {
    $runner = new FakeDumpService(decompressCode: 1);
    fakeDumps($runner);

    runBackup($this)->expectsOutputToContain('incomplete or corrupt')->assertFailed();

    Event::assertDispatched(BackupFailed::class);
    expect(File::exists(dumpPathFrom($runner->commands[0])))->toBeFalse();
});

it('does not upload an incomplete dump to Google Drive', function (): void {
    fakeDumps(new FakeDumpService(dumpContents: 'CREATE TABLE `orders`'));
    config()->set('database-backup.storage.disk', 'google');
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
    Http::fake();

    runBackup($this)->assertFailed();

    Http::assertNothingSent();
});

it('finds the completion marker at the end of a large uncompressed dump', function (): void {
    config()->set('database-backup.storage.compress', false);
    fakeDumps(new FakeDumpService(dumpContents: str_repeat("INSERT INTO `orders` VALUES (1);\n", 500)."-- Dump completed on 2026-11-30 10:00:00\n"));

    runBackup($this)->assertSuccessful();
});

it('fails when the completion marker is not on the last line', function (): void {
    config()->set('database-backup.storage.compress', false);
    fakeDumps(new FakeDumpService(dumpContents: "-- Dump completed on 2026-11-30 10:00:00\nINSERT INTO `orders` VALUES (1);\n"));

    runBackup($this)->assertFailed();
});
