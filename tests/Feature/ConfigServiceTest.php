<?php

declare(strict_types=1);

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
