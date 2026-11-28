<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Commands;

use Exception;
use Throwable;
use Illuminate\Support\Str;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Artisan;
use MarekMiklusek\DatabaseBackup\Enums\Driver;
use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;
use MarekMiklusek\DatabaseBackup\Events\BackupFailed;
use MarekMiklusek\DatabaseBackup\Events\BackupCreated;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;
use MarekMiklusek\DatabaseBackup\Services\GoogleService;

final class BackupRunCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'db-backup:run';

    /**
     * @var string
     */
    protected $description = 'Create a backup of the database (using --defaults-extra-file) and store it on the specified disk.';

    public function handle(ConfigService $service, RunsDumps $dumps): int
    {
        $this->line('');
        $this->info('Starting database backup...');

        try {
            $driver = $service->getDriver();
            $localDirectory = $service->localDirectory();

            $date = now()->format($service->filenameDateFormat());
            $filename = $service->filenamePrefix()."_{$date}.sql";

            File::ensureDirectoryExists($localDirectory);
            $localBackupPath = "{$localDirectory}/{$filename}";

            $credentialsFile = $this->writeCredentialsFile($service);

            try {
                $command = sprintf(
                    '%s --defaults-extra-file="%s" %s > "%s"',
                    $service->dumpBinary(),
                    $credentialsFile,
                    $service->mysqlDB('database'),
                    $localBackupPath,
                );

                $result = $dumps->run($command);
                $resultCode = $result['code'];
                $output = $result['output'];
            } finally {
                File::delete($credentialsFile);
            }

            if ($resultCode !== 0) {
                File::delete($localBackupPath);

                throw new Exception(
                    "Database backup failed (mysqldump exit code: {$resultCode}, mysqldump output: ".implode(PHP_EOL, $output).')'
                );
            }

            if ($service->usesBothDisks()) {
                $this->storeBackupToGoogle($localDirectory, $localBackupPath, true);
            } else {
                $driver === Driver::GOOGLE->value
                    ? $this->storeBackupToGoogle($localDirectory, $localBackupPath)
                    : $this->line("\033[32mBackup stored on disk:\033[0m \033[36m[".Driver::LOCAL->value."]\033[0m");
            }

            Event::dispatch(new BackupCreated);

            $this->line('');
            $this->line("\033[42m SUCCESS \033[0m Backup complete!");

            $this->backupCleanup($service->cleanupIsAutomatic());

            return Command::SUCCESS;
        } catch (Throwable $throwable) {
            Event::dispatch(new BackupFailed($throwable->getMessage()));
            $this->line("\033[41;97m ERROR \033[0m ".$throwable->getMessage());

            return Command::FAILURE;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Private functions
    |--------------------------------------------------------------------------
    */

    private function writeCredentialsFile(ConfigService $service): string
    {
        $suffix = Str::random(16);
        $path = storage_path("app/db-backup-{$suffix}.cnf");

        File::put($path, '');
        chmod($path, 0600);

        $contents = <<<CNF
            [client]
            user={$service->quoteOptionValue($service->mysqlDB('username'))}
            password={$service->quoteOptionValue($service->mysqlDB('password'))}
            host={$service->quoteOptionValue($service->mysqlDB('host'))}
            port={$service->mysqlDB('port')}
            CNF;

        File::put($path, $contents.$service->mysqlSslOptions());

        return $path;
    }

    private function storeBackupToGoogle(string $localDirectory, string $localBackupPath, bool $useBothDisks = false): void
    {
        (new GoogleService)->uploadBackup($localBackupPath);

        if ($useBothDisks) {
            $this->line("\033[32mBackup stored on both disks:\033[0m \033[36m[".Driver::LOCAL->value."]\033[0m \033[32mand\033[0m \033[36m[".Driver::GOOGLE->value."]\033[0m");

            return;
        }

        File::delete($localBackupPath);

        if (count(File::files($localDirectory)) === 0) {
            File::deleteDirectory($localDirectory);
        }

        $this->line("\033[32mBackup stored on disk:\033[0m \033[36m[".Driver::GOOGLE->value."]\033[0m");
    }

    private function backupCleanup(bool $automatic): void
    {
        if ($automatic) {
            $exitCode = Artisan::call(BackupCleanupCommand::class);
            $output = Artisan::output();
            if ($exitCode !== 0) {
                throw new Exception("Automatic cleanup failed: {$output}");
            }

            $this->info($output);
        }
    }
}
