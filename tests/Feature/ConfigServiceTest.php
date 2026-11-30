<?php

declare(strict_types=1);

use Tests\Fakes\FakeBinaryService;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;

beforeEach(function (): void {
    $this->service = new ConfigService;
});

it('reads storage values from the package config', function (): void {
    config()->set('database-backup.storage.directory', 'custom-backups');

    expect($this->service->storage('directory'))->toBe('custom-backups');
});

it('reads nested storage values with dot notation', function (): void {
    config()->set('database-backup.storage.filename.prefix', 'shop');

    expect($this->service->storage('filename.prefix'))->toBe('shop');
});

it('reads cleanup values', function (): void {
    config()->set('database-backup.cleanup.days_to_keep', 30);

    expect($this->service->cleanup('days_to_keep'))->toBe(30);
});

it('reads notification values', function (): void {
    config()->set('database-backup.notifications.mail.to', 'ops@example.com');

    expect($this->service->notifications('mail.to'))->toBe('ops@example.com');
});

it('throws when a config key does not exist', function (): void {
    $this->service->storage('does_not_exist');
})->throws(Exception::class, 'Config key [does_not_exist] not found');

it('builds the local directory from the filesystem root', function (): void {
    config()->set('filesystems.disks.local.root', '/srv/storage');
    config()->set('database-backup.storage.directory', 'dumps');

    expect($this->service->localDirectory())->toBe('/srv/storage/dumps');
});

it('compresses backups by default', function (): void {
    expect($this->service->compresses())->toBeTrue();
});

it('stops compressing when compression is turned off', function (): void {
    config()->set('database-backup.storage.compress', false);

    expect($this->service->compresses())->toBeFalse();
});

it('compresses when a published config predates the compress key', function (): void {
    config()->set('database-backup.storage', ['disk' => 'local', 'directory' => 'database-backups']);

    expect($this->service->compresses())->toBeTrue();
});

it('returns the compression binaries found on the PATH', function (): void {
    $service = new ConfigService(new FakeBinaryService(['gzip', 'bash']));

    expect($service->gzipBinary())->toBe('gzip')
        ->and($service->bashBinary())->toBe('bash');
});

it('fails when gzip is not on the PATH', function (): void {
    new ConfigService(new FakeBinaryService(['bash']))->gzipBinary();
})->throws(Exception::class, 'Binary [gzip] was not found on the PATH, but compression needs it. Install it or set storage.compress to false in the database-backup config.');

it('fails when bash is not on the PATH', function (): void {
    new ConfigService(new FakeBinaryService(['gzip']))->bashBinary();
})->throws(Exception::class, 'Binary [bash] was not found on the PATH');
