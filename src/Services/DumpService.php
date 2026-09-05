<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Services;

use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;

final class DumpService implements RunsDumps
{
    /**
     * @return array{code: int, output: array<int, string>}
     */
    public function run(string $command): array
    {
        $output = [];
        $code = 0;

        exec($command, $output, $code);

        return ['code' => $code, 'output' => $output];
    }
}
