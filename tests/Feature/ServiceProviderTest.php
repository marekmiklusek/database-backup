<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use MarekMiklusek\DatabaseBackup\DatabaseBackupServiceProvider;

it('registers both artisan commands', function (): void {
    expect(array_keys(Artisan::all()))
        ->toContain('db-backup:run')
        ->toContain('db-backup:cleanup');
});

it('publishes its config under the tag the readme documents', function (): void {
    $paths = DatabaseBackupServiceProvider::pathsToPublish(
        DatabaseBackupServiceProvider::class,
        'database-backup-config'
    );

    expect($paths)->not->toBeEmpty()
        ->and(array_values($paths))->each->toEndWith('database-backup.php');
});

it('merges the package config so defaults are available', function (): void {
    expect(config('database-backup.storage.directory'))->toBe('database-backups')
        ->and(config('database-backup.cleanup.days_to_keep'))->toBe(14)
        ->and(config('database-backup.storage.google_disk'))->toBe('google');
});
