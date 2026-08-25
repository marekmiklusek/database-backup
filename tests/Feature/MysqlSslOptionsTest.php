<?php

declare(strict_types=1);

use MarekMiklusek\DatabaseBackup\Services\ConfigService;

beforeEach(function (): void {
    config()->set('database.connections.mysql', []);
    config()->set('database-backup.database', [
        'ssl_mode' => null,
        'ssl_ca' => null,
        'dump_client' => 'mysql',
        'dump_binary' => null,
    ]);

    $this->service = new ConfigService;
});

it('emits nothing when no SSL settings are present', function (): void {
    expect($this->service->mysqlSslOptions())->toBe('');
});

it('requires an encrypted connection without verifying the certificate', function (): void {
    config()->set('database-backup.database.ssl_mode', 'REQUIRED');

    expect($this->service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('verifies the certificate when a CA and VERIFY_CA are configured', function (): void {
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');
    config()->set('database-backup.database.ssl_mode', 'VERIFY_CA');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca=/etc/ssl/ca.pem')
        ->toContain('ssl-mode=VERIFY_CA');
});

it('falls back to REQUIRED when a CA is given without a verifying mode', function (): void {
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca=/etc/ssl/ca.pem')
        ->toContain('ssl-mode=REQUIRED');
});

it('emits MariaDB options instead of the MySQL-only ssl-mode', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');
    config()->set('database-backup.database.ssl_mode', 'REQUIRED');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-verify-server-cert=0')
        ->not->toContain('ssl-mode');
});

it('verifies the server certificate on MariaDB when asked to', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');
    config()->set('database-backup.database.ssl_ca', '/etc/ssl/ca.pem');
    config()->set('database-backup.database.ssl_mode', 'VERIFY_IDENTITY');

    expect($this->service->mysqlSslOptions())
        ->toContain('ssl-ca=/etc/ssl/ca.pem')
        ->toContain('ssl-verify-server-cert=1');
});

it('reads the CA from the mysql connection when the package config has none', function (): void {
    config()->set('database.connections.mysql.ssl_ca', '/from/connection.pem');

    expect($this->service->mysqlSslOptions())->toContain('ssl-ca=/from/connection.pem');
});

it('honours the PDO option when the app opted out of verification', function (): void {
    config()->set('database.connections.mysql.options', [
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);

    expect($this->service->mysqlSslOptions())->toContain('ssl-mode=REQUIRED');
});

it('uses mysqldump by default', function (): void {
    expect($this->service->dumpBinary())->toBe('mysqldump');
});

it('uses mariadb-dump when the client is MariaDB', function (): void {
    config()->set('database-backup.database.dump_client', 'mariadb');

    expect($this->service->dumpBinary())->toBe('mariadb-dump');
});

it('lets an explicit binary path win', function (): void {
    config()->set('database-backup.database.dump_binary', '/usr/local/bin/mysqldump');

    expect($this->service->dumpBinary())->toBe('/usr/local/bin/mysqldump');
});
