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

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            if ($directory === '') {
                continue;
            }

            foreach ($this->extensions() as $extension) {
                if ($this->isRunnable($directory.DIRECTORY_SEPARATOR.$binary.$extension)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function extensions(): array
    {
        $pathExt = $this->onWindows() ? getenv('PATHEXT') : false;

        return is_string($pathExt) && $pathExt !== ''
            ? array_merge(explode(PATH_SEPARATOR, $pathExt), [''])
            : [''];
    }

    private function isRunnable(string $candidate): bool
    {
        return $this->onWindows()
            ? is_file($candidate)
            : is_executable($candidate);
    }

    private function onWindows(): bool
    {
        return DIRECTORY_SEPARATOR === '\\';
    }
}
