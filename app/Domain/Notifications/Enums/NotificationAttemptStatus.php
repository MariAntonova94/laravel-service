<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Enums;

enum NotificationAttemptStatus: string
{
    case Started = 'started';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
