<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Commands;

use Exception;
use Throwable;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Carbon\Exceptions\InvalidFormatException;
use MarekMiklusek\DatabaseBackup\Enums\Driver;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;
use MarekMiklusek\DatabaseBackup\Services\GoogleService;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupFailedNotification;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupSuccessNotification;

final class BackupCleanupCommand extends Command
{
    private const array BACKUP_EXTENSIONS = ['.sql.gz', '.sql'];

    /**
     * @var string
     */
    protected $signature = 'db-backup:cleanup';

    /**
     * @var string
     */
    protected $description = 'Cleanup old backups based on the number of days specified in the config file.';

    public function handle(ConfigService $service): int
    {
        $this->line('');
        $this->info('Starting database backup cleanup...');

        try {
            $driver = $service->getDriver();
            $daysToKeep = $service->daysToKeep();

            if ($daysToKeep === 0) {
                $this->line('');
                $this->line("\033[30;43m WARN \033[0m \033[97mCleanup is disabled in the config file, 'days_to_keep' is set to \033[1;33m{$daysToKeep}\033[0m");

                return Command::SUCCESS;
            }

            $this->line("\033[32mCleaning up backups older than \033[1;33m{$daysToKeep}\033[0m \033[32mon disk:\033[0m \033[36m[{$driver}]\033[32m...\033[0m");

            if ($service->usesBothDisks()) {
                $this->cleanupLocalBackups($service, $daysToKeep);
                $this->cleanupGoogleBackups($service, $daysToKeep);
                $this->line("\033[42m SUCCESS \033[0m Cleanup complete for both disks!");
            } else {
                $driver === Driver::GOOGLE->value
                    ? $this->cleanupGoogleBackups($service, $daysToKeep)
                    : $this->cleanupLocalBackups($service, $daysToKeep);

                $this->line('');
                $this->line("\033[42m SUCCESS \033[0m Cleanup complete!");
            }

            if ($service->notifications('events.cleanup_successful')) {
                Notification::route('mail', $service->notificationRecipient())
                    ->notify(new CleanupSuccessNotification);
            }

            return Command::SUCCESS;

        } catch (Throwable $throwable) {
            if ($service->notifications('events.cleanup_failed')) {
                Notification::route('mail', $service->notificationRecipient())
                    ->notify(new CleanupFailedNotification($throwable->getMessage()));
            }

            $this->line("\033[41;97m ERROR \033[0m ".$throwable->getMessage());

            return Command::FAILURE;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Private functions
    |--------------------------------------------------------------------------
    */

    private function cleanupLocalBackups(ConfigService $service, int $daysToKeep): void
    {
        $localDirectory = $service->localDirectory();

        if (! File::exists($localDirectory)) {
            throw new Exception("Directory not found: {$localDirectory}");
        }

        $countDeleted = 0;
        $prefix = $service->filenamePrefix();
        $dateFormat = $service->filenameDateFormat();

        foreach (File::files($localDirectory) as $file) {
            if (! $this->isBackupFile($file->getFilename(), $prefix)) {
                continue;
            }

            $created = $this->backupCreatedAt($file->getFilename(), $prefix, $dateFormat)
                ?? Carbon::createFromTimestamp($file->getMTime());

            if ($created->diffInDays(now()) < $daysToKeep) {
                continue;
            }

            $countDeleted++;
            $this->line(sprintf(
                "\033[32mDeleting old \033[36m[%s]\033[32m backup: \033[1;97m%s\033[0m (Created: \033[1;33m%s\033[0m, Last Modified: \033[1;33m%s\033[0m)",
                Driver::LOCAL->value,
                $file->getFilename(),
                $created->toDateTimeString(),
                Carbon::createFromTimestamp($file->getMTime())->toDateTimeString()
            ));

            File::delete($file->getPathname());
        }

        if ($countDeleted === 0) {
            $this->line('');
            $this->line("\033[97;44m INFO \033[0m No old \033[36m[".Driver::LOCAL->value."]\033[0m \033[97mbackups found\033[0m");
        }

        if (count(File::files($localDirectory)) === 0) {
            File::deleteDirectory($localDirectory);
        }
    }

    private function isBackupFile(string $filename, string $prefix): bool
    {
        return str_starts_with($filename, "{$prefix}_") && $this->backupExtension($filename) !== '';
    }

    private function backupExtension(string $filename): string
    {
        return array_find(
            self::BACKUP_EXTENSIONS,
            fn (string $extension): bool => str_ends_with($filename, $extension),
        ) ?? '';
    }

    private function backupCreatedAt(string $filename, string $prefix, string $dateFormat): ?Carbon
    {
        $stamp = mb_substr($filename, mb_strlen($prefix) + 1, -mb_strlen($this->backupExtension($filename)));

        try {
            return Carbon::rawCreateFromFormat($dateFormat, $stamp);
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private function cleanupGoogleBackups(ConfigService $service, int $daysToKeep): void
    {
        $countDeleted = 0;
        $prefix = $service->filenamePrefix();
        $googleService = new GoogleService;
        $files = $googleService->listBackups();

        foreach ($files as $file) {
            if (! $this->isBackupFile($file['name'], $prefix)) {
                continue;
            }

            $created = Carbon::parse($file['createdTime']);
            $lastModified = Carbon::parse($file['modifiedTime']);

            if ($created->diffInDays(now()) >= $daysToKeep) {
                $countDeleted++;
                $this->line(sprintf(
                    "\033[32mDeleting old \033[36m[%s]\033[32m backup: \033[1;97m%s\033[0m (Created: \033[1;33m%s\033[0m, Last Modified: \033[1;33m%s\033[0m)",
                    Driver::GOOGLE->value,
                    $file['name'],
                    $created->toDateTimeString(),
                    $lastModified->toDateTimeString()
                ));

                $googleService->deleteFile($file['id']);
            }
        }

        if ($countDeleted === 0) {
            $this->line('');
            $this->line("\033[97;44m INFO \033[0m No old \033[36m[".Driver::GOOGLE->value."]\033[0m \033[97mbackups found\033[0m");
        }
    }
}
