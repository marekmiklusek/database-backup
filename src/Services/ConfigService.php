<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Services;

use PDO;
use Exception;
use MarekMiklusek\DatabaseBackup\Enums\Driver;
use MarekMiklusek\DatabaseBackup\DatabaseBackupServiceProvider;

final class ConfigService
{
    private const string MYSQL = 'mysql';

    public function mysqlDB(string $key): string|int|bool
    {
        return $this->getConfigValue($key, self::MYSQL);
    }

    public function googleDisk(string $key): string|int|bool
    {
        return $this->getConfigValue($key, Driver::GOOGLE->value);
    }

    public function mysqlSslOptions(): string
    {
        $connection = $this->mysqlConnection();
        $options = is_array($connection['options'] ?? null) ? $connection['options'] : [];

        $client = mb_strtolower($this->packageString('database.dump_client') ?: 'mysql');

        $sslCa = $this->packageString('database.ssl_ca')
            ?: $this->stringOrEmpty($connection['ssl_ca'] ?? null)
            ?: $this->stringOrEmpty($connection['sslca'] ?? null)
            ?: $this->stringOrEmpty($options[PDO::MYSQL_ATTR_SSL_CA] ?? null);

        $sslMode = mb_strtoupper(
            $this->packageString('database.ssl_mode')
                ?: $this->stringOrEmpty($connection['ssl_mode'] ?? null)
                ?: $this->stringOrEmpty($connection['sslmode'] ?? null)
        );

        $skipVerify = array_key_exists(PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT, $options)
            && $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] === false;

        if ($sslCa === '' && $sslMode === '' && ! $skipVerify) {
            return '';
        }

        $verify = $sslCa !== '' && in_array($sslMode, ['VERIFY_CA', 'VERIFY_IDENTITY'], true);

        $lines = [];

        if ($client === 'mariadb') {
            $lines[] = 'ssl';
            if ($sslCa !== '') {
                $lines[] = "ssl-ca={$sslCa}";
            }
            $lines[] = 'ssl-verify-server-cert='.($verify ? '1' : '0');
        } else {
            if ($sslCa !== '') {
                $lines[] = "ssl-ca={$sslCa}";
            }
            $lines[] = 'ssl-mode='.($verify ? ($sslMode ?: 'VERIFY_CA') : 'REQUIRED');
        }

        return PHP_EOL.implode(PHP_EOL, $lines).PHP_EOL;
    }

    public function dumpBinary(): string
    {
        $binary = $this->packageString('database.dump_binary');

        if ($binary !== '') {
            return $binary;
        }

        return mb_strtolower($this->packageString('database.dump_client')) === 'mariadb'
            ? 'mariadb-dump'
            : 'mysqldump';
    }

    public function storage(string $key): string|int|bool
    {
        return $this->getConfigValue($key, 'storage');
    }

    public function cleanup(string $key): string|int|bool
    {
        return $this->getConfigValue($key, 'cleanup');
    }

    public function notifications(string $key): string|int|bool
    {
        return $this->getConfigValue($key, 'notifications');
    }

    public function daysToKeep(): int
    {
        return (int) $this->cleanup('days_to_keep');
    }

    public function cleanupIsAutomatic(): bool
    {
        return (bool) $this->cleanup('automatic');
    }

    public function filenameDateFormat(): string
    {
        return (string) $this->storage('filename.date_format');
    }

    public function filenamePrefix(): string
    {
        return (string) $this->storage('filename.prefix');
    }

    public function notificationRecipient(): string
    {
        return (string) $this->notifications('mail.to');
    }

    /**
     * @return array{address: string, name: string}
     */
    public function notificationSender(): array
    {
        return [
            'address' => (string) $this->notifications('mail.from.address'),
            'name' => (string) $this->notifications('mail.from.name'),
        ];
    }

    public function usesBothDisks(): bool
    {
        return (bool) $this->storage('use_both_disks');
    }

    public function googleDiskName(): string
    {
        $configured = config(DatabaseBackupServiceProvider::CONFIG_NAME.'.storage.google_disk');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $this->storage('disk');

        return Driver::GOOGLE->value;
    }

    public function localDirectory(): string
    {
        $localRoot = $this->stringOrEmpty(config('filesystems.disks.local.root'));

        return $localRoot.'/'.$this->storage('directory');
    }

    public function getDriver(): string
    {
        $disk = (string) $this->storage('disk');
        $disks = config('filesystems.disks');

        if (! is_array($disks) || ! array_key_exists($disk, $disks)) {
            throw new Exception("Disk: [{$disk}] not found in configuration file: filesystems/disks");
        }

        $driver = $this->stringOrEmpty(config("filesystems.disks.{$disk}.driver"));

        if (! in_array($driver, Driver::values(), true)) {
            throw new Exception("Disk: [{$disk}] is not supported by this package");
        }

        return $driver;
    }

    /*
    |--------------------------------------------------------------------------
    | Private functions
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<string, mixed>
     */
    private function mysqlConnection(): array
    {
        $connection = config('database.connections.mysql', []);

        if (! is_array($connection)) {
            return [];
        }

        /** @var array<string, mixed> $connection */
        return $connection;
    }

    private function packageString(string $key): string
    {
        return $this->stringOrEmpty(config(DatabaseBackupServiceProvider::CONFIG_NAME.'.'.$key));
    }

    private function stringOrEmpty(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function getConfigValue(string $key, string $configKey): string|int|bool
    {
        $config = match ($configKey) {
            self::MYSQL => config('database.connections.mysql'),
            Driver::GOOGLE->value => config('filesystems.disks.'.$this->googleDiskName()),
            default => config(DatabaseBackupServiceProvider::CONFIG_NAME.'.'.$configKey)
        };

        if (! is_array($config)) {
            $this->throwConfigKeyNotFoundException($configKey);
        }

        $value = data_get($config, $key);

        if ($value === null) {
            $this->throwConfigKeyNotFoundException($key);
        }

        if (! is_string($value) && ! is_int($value) && ! is_bool($value)) {
            throw new Exception("Config key [{$key}] must be a string, an integer or a boolean");
        }

        return $value;
    }

    /**
     * @phpstan-return never
     *
     * @throws Exception
     */
    private function throwConfigKeyNotFoundException(string $configKey): never
    {
        throw new Exception("Config key [{$configKey}] not found in the configuration file");
    }
}
