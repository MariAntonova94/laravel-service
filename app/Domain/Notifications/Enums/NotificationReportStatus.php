<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Enums;

enum NotificationReportStatus: string
{
    case Processing = 'processing';
    case Ready = 'ready';
    case Error = 'error';
}
