<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use MarekMiklusek\DatabaseBackup\Events\BackupFailed;
use MarekMiklusek\DatabaseBackup\Events\BackupCreated;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;
use MarekMiklusek\DatabaseBackup\Listeners\SendBackupNotification;
use MarekMiklusek\DatabaseBackup\Notifications\BackupFailedNotification;
use MarekMiklusek\DatabaseBackup\Notifications\BackupSuccessNotification;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupFailedNotification;
use MarekMiklusek\DatabaseBackup\Notifications\CleanupSuccessNotification;

beforeEach(function (): void {
    Notification::fake();

    config()->set('database-backup.notifications.mail.to', 'ops@example.com');
    config()->set('database-backup.notifications.mail.from.address', 'backups@example.com');
    config()->set('database-backup.notifications.mail.from.name', 'Backups');
});

it('notifies on a successful backup when the event is enabled', function (): void {
    config()->set('database-backup.notifications.events.backup_successful', true);

    new SendBackupNotification(new ConfigService)->handle(new BackupCreated);

    Notification::assertSentOnDemand(BackupSuccessNotification::class);
});

it('notifies on a failed backup when the event is enabled', function (): void {
    config()->set('database-backup.notifications.events.backup_failed', true);

    new SendBackupNotification(new ConfigService)->handle(new BackupFailed('dump exploded'));

    Notification::assertSentOnDemand(BackupFailedNotification::class);
});

it('stays silent when the success event is disabled', function (): void {
    config()->set('database-backup.notifications.events.backup_successful', false);

    new SendBackupNotification(new ConfigService)->handle(new BackupCreated);

    Notification::assertNothingSent();
});

it('stays silent when the failure event is disabled', function (): void {
    config()->set('database-backup.notifications.events.backup_failed', false);

    new SendBackupNotification(new ConfigService)->handle(new BackupFailed('dump exploded'));

    Notification::assertNothingSent();
});

it('builds the success mail', function (): void {
    $mail = new BackupSuccessNotification('backups@example.com', 'Backups')->toMail(new stdClass);

    expect($mail->subject)->toBe('Database Backup Successful');
});

it('builds the failure mail carrying the error', function (): void {
    $mail = new BackupFailedNotification('disk full', 'backups@example.com', 'Backups')->toMail(new stdClass);

    expect($mail->subject)->toBe('Database Backup Failed');
});

it('builds the cleanup success mail', function (): void {
    $mail = (new CleanupSuccessNotification)->toMail(new stdClass);

    expect($mail->subject)->toBe('Database Cleanup Successful');
});

it('builds the cleanup failure mail', function (): void {
    $mail = new CleanupFailedNotification('permission denied')->toMail(new stdClass);

    expect($mail->subject)->toBe('Database Cleanup Failed');
});

it('delivers every notification over mail only', function (): void {
    $notifiable = new stdClass;

    expect(new BackupSuccessNotification('a@b.c', 'B')->via($notifiable))->toBe(['mail'])
        ->and(new BackupFailedNotification('x', 'a@b.c', 'B')->via($notifiable))->toBe(['mail'])
        ->and((new CleanupSuccessNotification)->via($notifiable))->toBe(['mail'])
        ->and(new CleanupFailedNotification('x')->via($notifiable))->toBe(['mail']);
});

it('exposes an empty array representation', function (): void {
    $notifiable = new stdClass;

    expect(new BackupSuccessNotification('a@b.c', 'B')->toArray($notifiable))->toBe([])
        ->and(new BackupFailedNotification('x', 'a@b.c', 'B')->toArray($notifiable))->toBe([])
        ->and((new CleanupSuccessNotification)->toArray($notifiable))->toBe([])
        ->and(new CleanupFailedNotification('x')->toArray($notifiable))->toBe([]);
});

it('puts the error message into the failure mails', function (): void {
    $backup = new BackupFailedNotification('disk full', 'a@b.c', 'B')->toMail(new stdClass);
    $cleanup = new CleanupFailedNotification('permission denied')->toMail(new stdClass);

    expect($backup->introLines)->toContain('Error: disk full')
        ->and($cleanup->introLines)->toContain('Error: permission denied');
});
