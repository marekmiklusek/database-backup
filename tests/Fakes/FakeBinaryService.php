<?php

declare(strict_types=1);

namespace Tests\Fakes;

use MarekMiklusek\DatabaseBackup\Contracts\LocatesBinaries;

final readonly class FakeBinaryService implements LocatesBinaries
{
    /**
     * @param  array<int, string>  $present
     */
    public function __construct(private array $present = []) {}

    public function exists(string $binary): bool
    {
        return in_array($binary, $this->present, true);
    }
}
