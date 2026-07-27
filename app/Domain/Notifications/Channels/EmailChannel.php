<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Contracts\NotificationChannel;
use App\Domain\Notifications\DTO\ChannelResult;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class EmailChannel implements NotificationChannel
{
    public function send(Notification $notification): ChannelResult
    {
        Log::info('Email notification stub executed.', [
            'notification_id' => $notification->id,
            'user_id' => $notification->user_id,
        ]);

        return new ChannelResult('email-stub-'.Str::uuid()->toString());
    }
}
