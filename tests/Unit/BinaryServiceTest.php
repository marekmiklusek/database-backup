<?php

declare(strict_types=1);

use MarekMiklusek\DatabaseBackup\Services\BinaryService;

function withPath(string $path, Closure $assertions): void
{
    $original = getenv('PATH');
    putenv('PATH='.$path);

    try {
        $assertions();
    } finally {
        putenv('PATH='.(is_string($original) ? $original : ''));
    }
}

it('finds an executable that lives on the PATH', function (): void {
    $directory = sys_get_temp_dir().'/'.testDirectory('binary-service');
    @mkdir($directory, 0777, true);

    $binary = $directory.'/fake-dump';
    file_put_contents($binary, "#!/bin/sh\n");
    chmod($binary, 0755);

    withPath($directory, function () use ($binary): void {
        $service = new BinaryService;

        expect($service->exists('fake-dump'))->toBeTrue()
            ->and($service->exists('fake-dump'))->toBeTrue()
            ->and($service->exists('missing-dump'))->toBeFalse();

        @unlink($binary);
    });

    @rmdir($directory);
})->skipOnWindows();

it('reports nothing as executable when the PATH is empty', function (): void {
    withPath('', function (): void {
        expect((new BinaryService)->exists('mariadb-dump'))->toBeFalse();
    });
});

it('skips empty PATH segments', function (): void {
    withPath(PATH_SEPARATOR.PATH_SEPARATOR, function (): void {
        expect((new BinaryService)->exists('mariadb-dump'))->toBeFalse();
    });
});
