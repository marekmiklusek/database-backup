<?php

declare(strict_types=1);

use Tests\Fakes\FakeBinaryService;
use Illuminate\Support\Facades\File;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;
use MarekMiklusek\DatabaseBackup\Commands\BackupRunCommand;

beforeEach(function (): void {
    config()->set('database.connections.mysql', [
        'username' => 'dbuser',
        'password' => 's3cr3t-p4ssw0rd',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'shop',
    ]);
});

/**
 * @param  array<int, string>  $binariesOnPath
 */
function writeCredentials(array $binariesOnPath = []): string
{
    $command = new BackupRunCommand;
    $method = new ReflectionMethod($command, 'writeCredentialsFile');
    $path = $method->invoke($command, new ConfigService(new FakeBinaryService($binariesOnPath)));

    if (! is_string($path)) {
        throw new RuntimeException('Expected writeCredentialsFile() to return a path.');
    }

    return $path;
}

it('writes the credentials the dump client needs', function (): void {
    $path = writeCredentials();

    expect(File::get($path))
        ->toContain('[client]')
        ->toContain('user="dbuser"')
        ->toContain('password="s3cr3t-p4ssw0rd"')
        ->toContain('host="127.0.0.1"')
        ->toContain('port=3306');

    File::delete($path);
});

it('quotes and escapes a password the option file would otherwise cut at #', function (): void {
    config()->set('database.connections.mysql.password', 'a#b;c"d\\e f');

    $path = writeCredentials();

    expect(File::get($path))->toContain('password="a#b;c\\"d\\\\e f"'."\n");

    File::delete($path);
});

it('quotes and escapes the user and host', function (): void {
    config()->set('database.connections.mysql.username', 'db"user\\');
    config()->set('database.connections.mysql.host', 'db#host');

    $path = writeCredentials();

    expect(File::get($path))
        ->toContain('user="db\\"user\\\\"'."\n")
        ->toContain('host="db#host"'."\n");

    File::delete($path);
});

it('always asks the dump client for an encrypted connection', function (): void {
    $path = writeCredentials();

    expect(File::get($path))->toContain('ssl-mode=REQUIRED');

    File::delete($path);
});

it('speaks MariaDB SSL options when mariadb-dump is installed', function (): void {
    $path = writeCredentials(['mariadb-dump']);

    expect(File::get($path))
        ->toContain('ssl-verify-server-cert=0')
        ->not->toContain('ssl-mode');

    File::delete($path);
});

it('keeps the password unreadable to other users', function (): void {
    $path = writeCredentials();

    expect(mb_substr(sprintf('%o', fileperms($path)), -3))->toBe('600');

    File::delete($path);
})->skipOnWindows();

it('uses a unique filename so concurrent runs cannot collide', function (): void {
    $first = writeCredentials();
    $second = writeCredentials();

    expect($first)->not->toBe($second);

    File::delete($first);
    File::delete($second);
});
