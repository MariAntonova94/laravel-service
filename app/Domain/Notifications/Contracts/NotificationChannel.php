<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

use App\Domain\Notifications\DTO\ChannelResult;
use App\Models\Notification;

interface NotificationChannel
{
    public function send(Notification $notification): ChannelResult;
}
