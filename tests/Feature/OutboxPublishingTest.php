<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Notifications\Services\CreateNotificationService;
use App\Jobs\SendNotificationJob;
use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OutboxPublishingTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_outbox_message_is_published_to_queue(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $notification = app(CreateNotificationService::class)->create(
            $user,
            'Queued message.',
            'telegram'
        );

        $this->artisan('notifications:publish-outbox')
            ->assertSuccessful();

        $this->artisan('notifications:publish-outbox')
            ->assertSuccessful();

        Queue::assertPushed(
            SendNotificationJob::class,
            fn (SendNotificationJob $job): bool => $job->notificationId === $notification->id
        );
        Queue::assertPushed(SendNotificationJob::class, 1);

        $outbox = OutboxMessage::query()->firstOrFail();

        self::assertNotNull($outbox->published_at);
        self::assertSame(1, $outbox->attempts_count);
    }
}
