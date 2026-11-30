<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use MarekMiklusek\DatabaseBackup\Services\GoogleService;

const TOKEN_URL = 'https://oauth2.googleapis.com/token';
const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files*';
const FILES_URL = 'https://www.googleapis.com/drive/v3/files*';

beforeEach(function (): void {
    config()->set('database-backup.storage.disk', 'google');
    config()->set('filesystems.disks.google', [
        'driver' => 'google',
        'client_id' => 'cid',
        'client_secret' => 'secret',
        'refresh_token' => 'refresh',
        'folder_id' => 'folder-123',
    ]);
});

it('uploads a backup file to Drive', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        UPLOAD_URL => Http::response(['id' => 'file-1']),
    ]);

    $path = sys_get_temp_dir().'/upload-probe.sql';
    File::put($path, '-- dump');

    (new GoogleService)->uploadBackup($path);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'upload/drive/v3/files'));

    File::delete($path);
});

it('fails when the backup file cannot be read', function (): void {
    Http::fake([TOKEN_URL => Http::response(['access_token' => 'token-abc'])]);

    try {
        (new GoogleService)->uploadBackup(sys_get_temp_dir().'/does-not-exist.sql');
        $this->fail('Expected the upload to throw.');
    } catch (Exception $exception) {
        expect($exception->getMessage())->toContain('Failed to read backup file');
    }
});

it('fails when Drive rejects the upload', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        UPLOAD_URL => Http::response('quota exceeded', 403),
    ]);

    $path = sys_get_temp_dir().'/upload-probe.sql';
    File::put($path, '-- dump');

    try {
        (new GoogleService)->uploadBackup($path);
        $this->fail('Expected the upload to throw.');
    } catch (Exception $exception) {
        expect($exception->getMessage())->toContain('Failed to upload backup to Google Drive');
    } finally {
        File::delete($path);
    }
});

it('lists backups stored in the configured folder', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        FILES_URL => Http::response(['files' => [
            ['id' => '1', 'name' => 'shop_2025-01-01_00-00-00.sql', 'createdTime' => '2025-01-01T00:00:00Z', 'modifiedTime' => '2025-01-01T00:00:00Z'],
        ]]),
    ]);

    expect((new GoogleService)->listBackups())->toHaveCount(1);
});

it('returns an empty list when Drive reports no files', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        FILES_URL => Http::response([]),
    ]);

    expect((new GoogleService)->listBackups())->toBe([]);
});

it('fails when listing backups is rejected', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        FILES_URL => Http::response('nope', 500),
    ]);

    (new GoogleService)->listBackups();
})->throws(Exception::class, 'Failed to list backups from Google Drive');

it('deletes a file from Drive', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        FILES_URL => Http::response([], 204),
    ]);

    (new GoogleService)->deleteFile('file-1');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE');
});

it('fails when deleting a file is rejected', function (): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        FILES_URL => Http::response('nope', 404),
    ]);

    (new GoogleService)->deleteFile('file-1');
})->throws(Exception::class, 'Failed to delete file from Google Drive');

it('fails when Google will not issue an access token', function (): void {
    Http::fake([TOKEN_URL => Http::response('bad refresh token', 400)]);

    (new GoogleService)->listBackups();
})->throws(Exception::class, 'Failed to fetch access token');

it('fails when the token response carries no token', function (): void {
    Http::fake([TOKEN_URL => Http::response([])]);

    (new GoogleService)->listBackups();
})->throws(Exception::class, 'Google Drive returned no access token');

it('uploads a backup with the mime type of its extension', function (string $filename, string $mimeType): void {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'token-abc']),
        UPLOAD_URL => Http::response(['id' => 'file-1']),
    ]);

    $path = sys_get_temp_dir().'/'.$filename;
    File::put($path, '-- dump');

    try {
        (new GoogleService)->uploadBackup($path);
    } finally {
        File::delete($path);
    }

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'upload/drive/v3/files')
        && str_contains($request->body(), "Content-Type: {$mimeType}\r\n")
        && str_contains($request->body(), '"name":"'.$filename.'"'));
})->with([
    'compressed' => ['shop_2026-11-30_10-00-00.sql.gz', 'application/gzip'],
    'uncompressed' => ['shop_2026-11-30_10-00-00.sql', 'application/sql'],
]);
