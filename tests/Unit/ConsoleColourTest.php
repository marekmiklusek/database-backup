<?php

declare(strict_types=1);

it('never puts an escape sequence in a single-quoted string', function (string $file): void {
    $lines = file($file, FILE_IGNORE_NEW_LINES);

    expect($lines)->not->toBeFalse();

    $offenders = [];

    foreach ($lines === false ? [] : $lines as $number => $line) {
        if (preg_match("/'[^']*\\\\033[^']*'/", $line) === 1) {
            $offenders[] = $number + 1;
        }
    }

    expect($offenders)->toBe([]);
})->with([
    __DIR__.'/../../src/Commands/BackupRunCommand.php',
    __DIR__.'/../../src/Commands/BackupCleanupCommand.php',
]);

it('never stores a raw escape byte in the source', function (string $file): void {
    $contents = file_get_contents($file);

    expect($contents)->not->toBeFalse()
        ->and($contents === false ? '' : $contents)->not->toContain(chr(27));
})->with([
    __DIR__.'/../../src/Commands/BackupRunCommand.php',
    __DIR__.'/../../src/Commands/BackupCleanupCommand.php',
]);
