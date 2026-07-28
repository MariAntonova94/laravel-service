<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Notifications\Enums\NotificationAttemptStatus;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Services\NotificationChannelRegistry;
use App\Models\Notification;
use App\Models\NotificationAttempt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly string $notificationId,
    ) {
        $this->tries = max(1, (int) config('notifications.delivery.tries', 3));
        $this->timeout = max(1, (int) config('notifications.delivery.timeout_seconds', 30));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        $configured = config('notifications.delivery.backoff_seconds', [10, 60, 300]);

        if (! is_array($configured)) {
            return [10, 60, 300];
        }

        return array_values(array_map('intval', $configured));
    }

    /**
     * @return list<WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('notification:'.$this->notificationId))
                ->releaseAfter(10)
                ->expireAfter(120),
        ];
    }

    public function handle(NotificationChannelRegistry $registry): void
    {
        $attempt = DB::transaction(function (): ?NotificationAttempt {
            $notification = Notification::query()
                ->lockForUpdate()
                ->findOrFail($this->notificationId);

            if ($notification->status !== NotificationStatus::Processing) {
                return null;
            }

            $nextAttempt = $notification->attempts_count + 1;

            $notification->forceFill([
                'attempts_count' => $nextAttempt,
            ])->save();

            return NotificationAttempt::query()->create([
                'notification_id' => $notification->id,
                'attempt_number' => $nextAttempt,
                'status' => NotificationAttemptStatus::Started,
                'started_at' => now(),
            ]);
        });

        if ($attempt === null) {
            return;
        }

        $notification = Notification::query()->findOrFail($this->notificationId);

        try {
            $result = $registry->resolve($notification->channel)->send($notification);

            DB::transaction(function () use ($attempt, $result): void {
                $lockedNotification = Notification::query()
                    ->lockForUpdate()
                    ->findOrFail($this->notificationId);

                $attempt->forceFill([
                    'status' => NotificationAttemptStatus::Succeeded,
                    'provider_message_id' => $result->providerMessageId,
                    'finished_at' => now(),
                ])->save();

                if ($lockedNotification->status === NotificationStatus::Processing) {
                    $lockedNotification->markAsSent();
                }
            });
        } catch (Throwable $exception) {
            DB::transaction(function () use ($attempt, $exception): void {
                $attempt->forceFill([
                    'status' => NotificationAttemptStatus::Failed,
                    'error_message' => self::safeErrorMessage($exception),
                    'finished_at' => now(),
                ])->save();

                Notification::query()
                    ->whereKey($this->notificationId)
                    ->where('status', NotificationStatus::Processing->value)
                    ->update([
                        'last_error' => self::safeErrorMessage($exception),
                        'updated_at' => now(),
                    ]);
            });

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $notification = Notification::query()
                ->lockForUpdate()
                ->find($this->notificationId);

            if ($notification === null || $notification->status !== NotificationStatus::Processing) {
                return;
            }

            $notification->markAsError(
                $exception === null ? 'Unknown delivery error.' : self::safeErrorMessage($exception)
            );
        });
    }

    private static function safeErrorMessage(Throwable $exception): string
    {
        $message = preg_replace('/[\\x00-\\x1F\\x7F]/u', ' ', $exception->getMessage());

        return mb_substr(trim($message ?? 'Delivery error.'), 0, 2000);
    }
}
