<?php

declare(strict_types=1);

use MarekMiklusek\DatabaseBackup\Services\BinaryService;

it('finds an executable that lives on the PATH', function (): void {
    $directory = sys_get_temp_dir().'/'.testDirectory('binary-service');
    @mkdir($directory, 0777, true);

    $binary = $directory.'/fake-dump'.(DIRECTORY_SEPARATOR === '\\' ? '.bat' : '');
    file_put_contents($binary, '');
    chmod($binary, 0755);

    $original = getenv('PATH');
    putenv('PATH='.$directory);

    try {
        $service = new BinaryService;

        expect($service->exists('fake-dump'))->toBeTrue()
            ->and($service->exists('fake-dump'))->toBeTrue()
            ->and($service->exists('missing-dump'))->toBeFalse();
    } finally {
        putenv('PATH='.(is_string($original) ? $original : ''));
        @unlink($binary);
        @rmdir($directory);
    }
});

it('reports nothing as executable when the PATH is empty', function (): void {
    $original = getenv('PATH');
    putenv('PATH=');

    try {
        expect((new BinaryService)->exists('mariadb-dump'))->toBeFalse();
    } finally {
        putenv('PATH='.(is_string($original) ? $original : ''));
    }
});

it('skips empty PATH segments', function (): void {
    $original = getenv('PATH');
    putenv('PATH='.PATH_SEPARATOR.PATH_SEPARATOR);

    try {
        expect((new BinaryService)->exists('mariadb-dump'))->toBeFalse();
    } finally {
        putenv('PATH='.(is_string($original) ? $original : ''));
    }
});
