<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;
use MarekMiklusek\DatabaseBackup\Events\BackupFailed;
use MarekMiklusek\DatabaseBackup\Events\BackupCreated;
use MarekMiklusek\DatabaseBackup\Services\DumpService;
use MarekMiklusek\DatabaseBackup\Services\BinaryService;
use MarekMiklusek\DatabaseBackup\Commands\BackupRunCommand;
use MarekMiklusek\DatabaseBackup\Contracts\LocatesBinaries;
use MarekMiklusek\DatabaseBackup\Commands\BackupCleanupCommand;
use MarekMiklusek\DatabaseBackup\Listeners\SendBackupNotification;

final class DatabaseBackupServiceProvider extends ServiceProvider
{
    public const string CONFIG_NAME = 'database-backup';

    public function register(): void
    {
        $this->mergeConfigFrom($this->configPath(), self::CONFIG_NAME);

        $this->app->bind(RunsDumps::class, DumpService::class);
        $this->app->singleton(LocatesBinaries::class, BinaryService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                $this->configPath() => config_path(self::CONFIG_NAME.'.php'),
            ], self::CONFIG_NAME.'-config');

            $this->commands([
                BackupRunCommand::class,
                BackupCleanupCommand::class,
            ]);
        }

        Event::listen(
            [
                BackupCreated::class,
                BackupFailed::class,
            ],
            SendBackupNotification::class,
        );
    }

    private function configPath(): string
    {
        return __DIR__.'/../config/'.self::CONFIG_NAME.'.php';
    }
}
