<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Services;

use Exception;
use Pdo\Mysql;
use MarekMiklusek\DatabaseBackup\Enums\Driver;
use MarekMiklusek\DatabaseBackup\Contracts\LocatesBinaries;
use MarekMiklusek\DatabaseBackup\DatabaseBackupServiceProvider;

final readonly class ConfigService
{
    private const string MYSQL = 'mysql';

    private const string MARIADB = 'mariadb';

    private const string MARIADB_BINARY = 'mariadb-dump';

    private const string MYSQL_BINARY = 'mysqldump';

    private const string GZIP_BINARY = 'gzip';

    private const string BASH_BINARY = 'bash';

    private LocatesBinaries $binaries;

    public function __construct(?LocatesBinaries $binaries = null)
    {
        $this->binaries = $binaries ?? new BinaryService;
    }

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

        $sslCa = $this->packageString('database.ssl_ca')
            ?: $this->stringOrEmpty($connection['ssl_ca'] ?? null)
            ?: $this->stringOrEmpty($connection['sslca'] ?? null)
            ?: $this->stringOrEmpty($options[Mysql::ATTR_SSL_CA] ?? null);

        $sslMode = mb_strtoupper(
            $this->packageString('database.ssl_mode')
                ?: $this->stringOrEmpty($connection['ssl_mode'] ?? null)
                ?: $this->stringOrEmpty($connection['sslmode'] ?? null)
        );

        $verifyRequested = in_array($sslMode, ['VERIFY_CA', 'VERIFY_IDENTITY'], true);

        if ($verifyRequested && $sslCa === '') {
            throw new Exception(
                "SSL mode [{$sslMode}] requires a CA certificate. Set database.ssl_ca in the ".
                DatabaseBackupServiceProvider::CONFIG_NAME.' config, or lower the SSL mode to REQUIRED.'
            );
        }

        $skipVerify = array_key_exists(Mysql::ATTR_SSL_VERIFY_SERVER_CERT, $options)
            && $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] === false;

        $verify = $verifyRequested && ! $skipVerify;

        $lines = [];

        if ($this->dumpClient() === self::MARIADB) {
            $lines[] = 'ssl';

            if ($sslCa !== '') {
                $lines[] = 'ssl-ca='.$this->quoteOptionValue($sslCa);
            }

            $lines[] = 'ssl-verify-server-cert='.($verify ? '1' : '0');
        } else {
            if ($sslCa !== '') {
                $lines[] = 'ssl-ca='.$this->quoteOptionValue($sslCa);
            }

            $lines[] = 'ssl-mode='.($verify ? $sslMode : 'REQUIRED');
        }

        return PHP_EOL.implode(PHP_EOL, $lines).PHP_EOL;
    }

    public function quoteOptionValue(string|int|bool $value): string
    {
        $escaped = strtr((string) $value, ['\\' => '\\\\', '"' => '\\"']);

        return '"'.$escaped.'"';
    }

    public function dumpClient(): string
    {
        $configured = mb_strtolower($this->packageString('database.dump_client'));

        if ($configured !== '') {
            return $configured;
        }

        if (mb_stripos($this->packageString('database.dump_binary'), self::MARIADB) !== false) {
            return self::MARIADB;
        }

        return $this->binaries->exists(self::MARIADB_BINARY) ? self::MARIADB : self::MYSQL;
    }

    public function dumpBinary(): string
    {
        $binary = $this->packageString('database.dump_binary');

        if ($binary !== '') {
            return $binary;
        }

        return $this->dumpClient() === self::MARIADB
            ? self::MARIADB_BINARY
            : self::MYSQL_BINARY;
    }

    public function compresses(): bool
    {
        return (bool) config(DatabaseBackupServiceProvider::CONFIG_NAME.'.storage.compress', true);
    }

    public function gzipBinary(): string
    {
        return $this->requireCompressionBinary(self::GZIP_BINARY);
    }

    public function bashBinary(): string
    {
        return $this->requireCompressionBinary(self::BASH_BINARY);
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

    private function requireCompressionBinary(string $binary): string
    {
        if (! $this->binaries->exists($binary)) {
            throw new Exception(
                "Binary [{$binary}] was not found on the PATH, but compression needs it. Install it or set storage.compress to false in the ".
                DatabaseBackupServiceProvider::CONFIG_NAME.' config.'
            );
        }

        return $binary;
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
