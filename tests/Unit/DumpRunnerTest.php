<?php

declare(strict_types=1);

use MarekMiklusek\DatabaseBackup\Services\DumpRunner;

it('reports the exit code and output of the command it runs', function (): void {
    $result = (new DumpRunner)->run('echo hello');

    expect($result['code'])->toBe(0)
        ->and($result['output'])->toContain('hello');
});

it('reports a non-zero exit code when the command fails', function (): void {
    $result = (new DumpRunner)->run('exit 3');

    expect($result['code'])->toBe(3);
});
