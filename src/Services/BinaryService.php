<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Services;

use MarekMiklusek\DatabaseBackup\Contracts\LocatesBinaries;

final class BinaryService implements LocatesBinaries
{
    /**
     * @var array<string, bool>
     */
    private array $resolved = [];

    public function exists(string $binary): bool
    {
        return $this->resolved[$binary] ??= $this->search($binary);
    }

    private function search(string $binary): bool
    {
        $path = getenv('PATH');

        if (! is_string($path) || $path === '') {
            return false;
        }

        return array_any(
            explode(PATH_SEPARATOR, $path),
            fn (string $directory): bool => $directory !== ''
                && is_executable($directory.DIRECTORY_SEPARATOR.$binary),
        );
    }
}
