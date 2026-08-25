<?php

declare(strict_types=1);

namespace Tests\Fakes;

use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;

final class FakeDumpRunner implements RunsDumps
{
    /**
     * @var array<int, string>
     */
    public array $commands = [];

    /**
     * @param  array<int, string>  $output
     */
    public function __construct(
        private readonly int $code = 0,
        private readonly array $output = [],
        private readonly string $dumpContents = '-- dump',
    ) {}

    /**
     * @return array{code: int, output: array<int, string>}
     */
    public function run(string $command): array
    {
        $this->commands[] = $command;

        if ($this->code === 0) {
            $this->writeDumpFile($command);
        }

        return ['code' => $this->code, 'output' => $this->output];
    }

    private function writeDumpFile(string $command): void
    {
        if (preg_match('/> "([^"]+)"/', $command, $matches) !== 1) {
            return;
        }

        file_put_contents($matches[1], $this->dumpContents);
    }
}
