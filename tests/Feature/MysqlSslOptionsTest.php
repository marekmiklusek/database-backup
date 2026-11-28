<?php

declare(strict_types=1);

use Pdo\Mysql;
use Tests\Fakes\FakeBinaryService;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;

beforeEach(function (): void {
    config()->set('database.connections.mysql', []);
    config()->set('database-backup.database', [
        'ssl_mode' => null,
        'ssl_ca' => null,
        'dump_client' => null,
        'dump_binary' => null,
    ]);

    $this->service = new ConfigService(new FakeBinaryService);
});

it('encrypts without verifying when nothing is configured', function (): void {
    expect($this->service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('requires an encrypted connection without verifying the certificate', function (): void {
    config()->set('database-backup.database.ssl_mode', 'REQUIRED');

    expect($this->service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('verifies the certificate when a CA and VERIFY_CA are configured', function (): void {
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');
    config()->set('database-backup.database.ssl_mode', 'VERIFY_CA');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca="/etc/ssl/ca.pem"')
        ->toContain('ssl-mode=VERIFY_CA');
});

it('falls back to REQUIRED when a CA is given without a verifying mode', function (): void {
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca="/etc/ssl/ca.pem"')
        ->toContain('ssl-mode=REQUIRED');
});

it('refuses to verify the certificate when no CA is available', function (): void {
    config()->set('database-backup.database.ssl_mode', 'VERIFY_IDENTITY');

    expect(fn (): string => $this->service->mysqlSslOptions())
        ->toThrow(Exception::class, 'SSL mode [VERIFY_IDENTITY] requires a CA certificate');
});

it('emits MariaDB options instead of the MySQL-only ssl-mode', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-verify-server-cert=0')
        ->not->toContain('ssl-mode');
});

it('verifies the server certificate on MariaDB when asked to', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');
    config()->set('database-backup.database.ssl_mode', 'VERIFY_IDENTITY');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca="/etc/ssl/ca.pem"')
        ->toContain('ssl-verify-server-cert=1');
});

it('quotes and escapes a CA path with spaces, # and backslashes', function (): void {
    config()->set('database-backup.database.ssl_ca', 'C:\\My Certs\\#1 "ca".pem');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca="C:\\\\My Certs\\\\#1 \\"ca\\".pem"'.PHP_EOL);
});

it('quotes and escapes a CA path in the MariaDB dialect', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/my #ca.pem');

    expect($this->service->mysqlSslOptions())->toContain('ssl-ca="/etc/ssl/my #ca.pem"'.PHP_EOL);
});

it('reads the CA from the mysql connection when the package config has none', function (): void {
    config()->set('database.connections.mysql.ssl_ca', '/from/connection.pem');

    expect($this->service->mysqlSslOptions())->toContain('ssl-ca="/from/connection.pem"');
});

it('honours the PDO option when the app opted out of verification', function (): void {
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');
    config()->set('database-backup.database.ssl_mode', 'VERIFY_CA');
    config()->set('database.connections.mysql.options', [
        Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);

    expect($this->service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('emits MariaDB options when mariadb-dump is on the PATH', function (): void {
    $service = new ConfigService(new FakeBinaryService(['mariadb-dump']));

    expect($service->mysqlSslOptions())
        ->toContain('ssl-verify-server-cert=0')
        ->not->toContain('ssl-mode');
});

it('uses mysqldump when mariadb-dump is not installed', function (): void {
    expect($this->service->dumpBinary())->toBe('mysqldump');
});

it('auto-detects mariadb-dump from the PATH', function (): void {
    $service = new ConfigService(new FakeBinaryService(['mariadb-dump']));

    expect($service->dumpBinary())->toBe('mariadb-dump');
});

it('uses mariadb-dump when the client is pinned to MariaDB', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');

    expect($this->service->dumpBinary())->toBe('mariadb-dump');
});

it('keeps the MySQL dialect when the client is pinned to mysql', function (): void {
    config()->set('database-backup.database.dump_client', 'mysql');

    $service = new ConfigService(new FakeBinaryService(['mariadb-dump']));

    expect($service->dumpBinary())->toBe('mysqldump')
        ->and($service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('lets an explicit binary path win', function (): void {
    config()->set('database-backup.database.dump_binary', '/usr/local/bin/mysqldump');

    expect($this->service->dumpBinary())->toBe('/usr/local/bin/mysqldump');
});

it('infers the MariaDB dialect from an explicit mariadb-dump path', function (): void {
    config()->set('database-backup.database.dump_binary', '/usr/bin/mariadb-dump');

    expect($this->service->dumpBinary())->toBe('/usr/bin/mariadb-dump')
        ->and($this->service->mysqlSslOptions())->toContain('ssl-verify-server-cert=0');
});
