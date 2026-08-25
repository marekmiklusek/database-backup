<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Listeners;

use Illuminate\Support\Facades\Notification;
use MarekMiklusek\DatabaseBackup\Events\BackupFailed;
use MarekMiklusek\DatabaseBackup\Events\BackupCreated;
use MarekMiklusek\DatabaseBackup\Services\ConfigService;
use MarekMiklusek\DatabaseBackup\Notifications\BackupFailedNotification;
use MarekMiklusek\DatabaseBackup\Notifications\BackupSuccessNotification;

final readonly class SendBackupNotification
{
    public function __construct(private ConfigService $service) {}

    public function handle(BackupCreated|BackupFailed $event): void
    {
        $shouldNotify = $event instanceof BackupCreated
            ? $this->service->notifications('events.backup_successful')
            : $this->service->notifications('events.backup_failed');

        if (! $shouldNotify) {
            return;
        }

        Notification::route('mail', $this->service->notificationRecipient())
            ->notify($this->createNotification($event));
    }

    private function createNotification(BackupCreated|BackupFailed $event): BackupSuccessNotification|BackupFailedNotification
    {
        $from = $this->service->notificationSender();

        return $event instanceof BackupCreated
            ? new BackupSuccessNotification($from['address'], $from['name'])
            : new BackupFailedNotification($event->errorMessage, $from['address'], $from['name']);
    }
}
