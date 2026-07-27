<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateNotificationService
{
    public function create(User $user, string $message, string $channel): Notification
    {
        return DB::transaction(function () use ($user, $message, $channel): Notification {
            $notification = Notification::query()->create([
                'user_id' => $user->id,
                'message' => $message,
                'channel' => $channel,
                'status' => NotificationStatus::Processing,
                'attempts_count' => 0,
            ]);

            OutboxMessage::query()->create([
                'type' => OutboxMessage::TYPE_NOTIFICATION_CREATED,
                'aggregate_id' => $notification->id,
                'payload' => [
                    'notification_id' => $notification->id,
                ],
                'available_at' => now(),
                'attempts_count' => 0,
            ]);

            return $notification;
        });
    }
}
