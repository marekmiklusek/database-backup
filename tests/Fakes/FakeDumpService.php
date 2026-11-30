<?php

declare(strict_types=1);

namespace Tests\Fakes;

use MarekMiklusek\DatabaseBackup\Contracts\RunsDumps;

final class FakeDumpService implements RunsDumps
{
    public const string COMPLETE_DUMP = "CREATE TABLE `orders` (`id` int);\n-- Dump completed on 2026-11-30 10:00:00\n";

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
        private readonly string $dumpContents = self::COMPLETE_DUMP,
        private readonly int $decompressCode = 0,
    ) {}

    /**
     * @return array{code: int, output: array<int, string>}
     */
    public function run(string $command): array
    {
        $this->commands[] = $command;

        if (preg_match('/ -cd "([^"]+)"/', $command, $matches) === 1) {
            return $this->lastLineOf($matches[1]);
        }

        $this->writeDumpFile($command);

        return ['code' => $this->code, 'output' => $this->output];
    }

    private function writeDumpFile(string $command): void
    {
        if (preg_match('/> "([^"]+)"/', $command, $matches) !== 1) {
            return;
        }

        file_put_contents($matches[1], $this->code === 0 ? $this->dumpContents : '');
    }

    /**
     * @return array{code: int, output: array<int, string>}
     */
    private function lastLineOf(string $path): array
    {
        if ($this->decompressCode !== 0) {
            return ['code' => $this->decompressCode, 'output' => []];
        }

        $lines = explode("\n", mb_rtrim((string) file_get_contents($path)));

        return ['code' => 0, 'output' => [end($lines)]];
    }
}
