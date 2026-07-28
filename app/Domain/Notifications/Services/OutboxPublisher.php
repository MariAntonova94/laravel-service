<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Jobs\GenerateNotificationReportJob;
use App\Jobs\SendNotificationJob;
use App\Models\OutboxMessage;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

final class OutboxPublisher
{
    public function publishPending(int $limit): int
    {
        $handled = 0;

        for ($index = 0; $index < $limit; $index++) {
            $messageHandled = DB::transaction(function (): bool {
                $message = OutboxMessage::query()
                    ->whereNull('published_at')
                    ->where('available_at', '<=', now())
                    ->orderBy('created_at')
                    ->lockForUpdate()
                    ->first();

                if ($message === null) {
                    return false;
                }

                try {
                    match ($message->type) {
                        OutboxMessage::TYPE_NOTIFICATION_CREATED => SendNotificationJob::dispatch(
                            $message->aggregate_id
                        )->onQueue('notifications'),
                        OutboxMessage::TYPE_NOTIFICATION_REPORT_CREATED => GenerateNotificationReportJob::dispatch(
                            $message->aggregate_id
                        )->onQueue('reports'),
                        default => throw new LogicException(
                            sprintf('Unsupported outbox type: %s', $message->type)
                        ),
                    };

                    $message->forceFill([
                        'published_at' => now(),
                        'attempts_count' => $message->attempts_count + 1,
                        'last_error' => null,
                    ])->save();
                } catch (Throwable $exception) {
                    $delay = (int) config('notifications.outbox.retry_delay_seconds', 60);

                    $message->forceFill([
                        'attempts_count' => $message->attempts_count + 1,
                        'last_error' => self::safeErrorMessage($exception),
                        'available_at' => now()->addSeconds(max(1, $delay)),
                    ])->save();
                }

                return true;
            });

            if (! $messageHandled) {
                break;
            }

            $handled++;
        }

        return $handled;
    }

    private static function safeErrorMessage(Throwable $exception): string
    {
        $message = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $exception->getMessage());

        return mb_substr(trim($message ?? 'Outbox publishing error.'), 0, 2000);
    }
}
