<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Notifications\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_can_be_created(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/notifications', [
            'user_id' => $user->id,
            'message' => 'Your order is ready.',
            'channel' => 'email',
        ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.status', NotificationStatus::Processing->value);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'message' => 'Your order is ready.',
            'channel' => 'email',
            'status' => NotificationStatus::Processing->value,
        ]);

        $this->assertDatabaseHas('outbox_messages', [
            'type' => 'notification.created',
            'published_at' => null,
        ]);
    }

    public function test_notification_validation_rejects_invalid_payload(): void
    {
        $response = $this->postJson('/api/notifications', [
            'user_id' => 999999,
            'message' => str_repeat('x', 501),
            'channel' => 'sms',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'message', 'channel']);
    }

    public function test_notification_status_can_be_retrieved(): void
    {
        $notification = Notification::factory()->sent()->create();

        $this->getJson('/api/notifications/'.$notification->id)
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.status', NotificationStatus::Sent->value);
    }

    public function test_user_history_can_be_filtered_by_status_and_channel(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Notification::factory()->for($user)->sent()->create(['channel' => 'email']);
        Notification::factory()->for($user)->failed()->create(['channel' => 'telegram']);
        Notification::factory()->for($user)->sent()->create(['channel' => 'telegram']);
        Notification::factory()->for($otherUser)->sent()->create(['channel' => 'email']);

        $response = $this->getJson(
            sprintf(
                '/api/users/%d/notifications?status=%s&channel=email',
                $user->id,
                NotificationStatus::Sent->value
            )
        );

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $user->id)
            ->assertJsonPath('data.0.channel', 'email')
            ->assertJsonPath('data.0.status', NotificationStatus::Sent->value);
    }

    public function test_internal_delivery_error_is_not_exposed_by_api(): void
    {
        $notification = Notification::factory()->failed()->create([
            'last_error' => 'Secret provider response.',
        ]);

        $this->getJson('/api/notifications/'.$notification->id)
            ->assertOk()
            ->assertJsonMissing(['last_error' => 'Secret provider response.']);
    }
}
