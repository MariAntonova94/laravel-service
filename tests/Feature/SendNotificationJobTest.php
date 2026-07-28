<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Notifications\Contracts\NotificationChannel;
use App\Domain\Notifications\DTO\ChannelResult;
use App\Domain\Notifications\Enums\NotificationAttemptStatus;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Exceptions\ChannelDeliveryException;
use App\Domain\Notifications\Services\NotificationChannelRegistry;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SendNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_retry_policy_is_configured(): void
    {
        $job = new SendNotificationJob('00000000-0000-0000-0000-000000000000');

        self::assertSame(3, $job->tries);
        self::assertSame(30, $job->timeout);
        self::assertSame([10, 60, 300], $job->backoff());
    }

    public function test_already_sent_notification_is_not_processed_again(): void
    {
        $notification = Notification::factory()->sent()->create(['channel' => 'email']);

        $channel = new class implements NotificationChannel
        {
            public int $calls = 0;

            public function send(Notification $notification): ChannelResult
            {
                $this->calls++;

                return new ChannelResult('unexpected');
            }
        };

        $job = new SendNotificationJob($notification->id);
        $job->handle(new NotificationChannelRegistry(['email' => $channel]));

        self::assertSame(0, $channel->calls);
        self::assertSame(0, $notification->attempts()->count());
    }

    public function test_failed_callback_does_not_overwrite_sent_status(): void
    {
        $notification = Notification::factory()->sent()->create(['channel' => 'email']);

        (new SendNotificationJob($notification->id))->failed(
            new ChannelDeliveryException('Late duplicate failure.')
        );

        $notification->refresh();

        self::assertSame(NotificationStatus::Sent, $notification->status);
        self::assertNull($notification->last_error);
    }

    public function test_successful_delivery_marks_notification_as_sent(): void
    {
        $notification = Notification::factory()->create(['channel' => 'email']);

        $channel = new class implements NotificationChannel
        {
            public function send(Notification $notification): ChannelResult
            {
                return new ChannelResult('provider-123');
            }
        };

        $job = new SendNotificationJob($notification->id);
        $job->handle(new NotificationChannelRegistry(['email' => $channel]));

        $notification->refresh();

        self::assertSame(NotificationStatus::Sent, $notification->status);
        self::assertSame(1, $notification->attempts_count);
        self::assertNotNull($notification->sent_at);

        $this->assertDatabaseHas('notification_attempts', [
            'notification_id' => $notification->id,
            'status' => NotificationAttemptStatus::Succeeded->value,
            'provider_message_id' => 'provider-123',
        ]);
    }

    public function test_failed_delivery_is_recorded_and_final_failure_changes_status(): void
    {
        $notification = Notification::factory()->create(['channel' => 'email']);
        $exception = new ChannelDeliveryException('Provider unavailable.');

        $channel = new class($exception) implements NotificationChannel
        {
            public function __construct(
                private readonly ChannelDeliveryException $exception,
            ) {
            }

            public function send(Notification $notification): ChannelResult
            {
                throw $this->exception;
            }
        };

        $job = new SendNotificationJob($notification->id);

        try {
            $job->handle(new NotificationChannelRegistry(['email' => $channel]));
            self::fail('Expected ChannelDeliveryException was not thrown.');
        } catch (ChannelDeliveryException $caught) {
            self::assertSame($exception, $caught);
        }

        $job->failed($exception);
        $notification->refresh();

        self::assertSame(NotificationStatus::Error, $notification->status);
        self::assertSame('Provider unavailable.', $notification->last_error);

        $this->assertDatabaseHas('notification_attempts', [
            'notification_id' => $notification->id,
            'status' => NotificationAttemptStatus::Failed->value,
            'error_message' => 'Provider unavailable.',
        ]);
    }
}
