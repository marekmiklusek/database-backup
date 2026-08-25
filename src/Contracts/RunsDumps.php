<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Contracts;

interface RunsDumps
{
    /**
     * @return array{code: int, output: array<int, string>}
     */
    public function run(string $command): array;
}
