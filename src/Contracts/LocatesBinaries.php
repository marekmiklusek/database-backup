<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Contracts;

interface LocatesBinaries
{
    public function exists(string $binary): bool;
}
