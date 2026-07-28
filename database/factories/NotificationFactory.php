<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Notifications\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
final class NotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'message' => fake()->sentence(),
            'channel' => fake()->randomElement(['email', 'telegram']),
            'status' => NotificationStatus::Processing,
            'attempts_count' => 0,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => NotificationStatus::Sent,
            'sent_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => NotificationStatus::Error,
            'last_error' => 'Simulated failure.',
        ]);
    }
}
