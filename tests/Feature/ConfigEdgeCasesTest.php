<?php

declare(strict_types=1);

use Tests\Fakes\FakeBinaryService;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;

beforeEach(function (): void {
    $this->service = new ConfigService(new FakeBinaryService);
});

it('falls back to the google disk name when none is configured', function (): void {
    config()->set('database-backup.storage.google_disk');
    config()->set('database-backup.storage.disk', 'local');

    expect($this->service->googleDiskName())->toBe('google');
});

it('keeps using the configured disk when it is already the google one', function (): void {
    config()->set('database-backup.storage.google_disk');
    config()->set('database-backup.storage.disk', 'google');

    expect($this->service->googleDiskName())->toBe('google');
});

it('treats a missing mysql connection as empty', function (): void {
    config()->set('database.connections.mysql', 'not-an-array');

    expect($this->service->mysqlSslOptions())->toBe(PHP_EOL.'ssl-mode=REQUIRED'.PHP_EOL);
});

it('throws when the config section is not an array', function (): void {
    config()->set('database-backup.storage', 'not-an-array');

    $this->service->storage('disk');
})->throws(Exception::class, 'Config key [storage] not found');

it('throws when a config value is neither string, int nor bool', function (): void {
    config()->set('database-backup.storage.filename', ['prefix' => ['unexpected' => 'array']]);

    $this->service->storage('filename.prefix');
})->throws(Exception::class, 'must be a string, an integer or a boolean');
