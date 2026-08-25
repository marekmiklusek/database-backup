<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

final class BackupSuccessNotification extends Notification
{
    use Queueable;

    public function __construct(private string $fromAddress, private string $fromName)
    {
        //
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from($this->fromAddress, $this->fromName)
            ->subject('Database Backup Successful')
            ->line('Great news! Your database backup has completed successfully.')
            ->line('Thank you for using our backup package!');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
