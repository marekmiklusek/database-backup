<?php

declare(strict_types=1);

namespace MarekMiklusek\DatabaseBackup\Events;

final class BackupFailed
{
    public function __construct(public string $errorMessage) {}
}
