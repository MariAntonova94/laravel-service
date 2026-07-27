<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Enums;

enum NotificationStatus: string
{
    case Processing = 'processing';
    case Sent = 'sent';
    case Error = 'error';
}
