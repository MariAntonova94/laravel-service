<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Contracts\NotificationChannel;
use App\Domain\Notifications\Exceptions\UnsupportedNotificationChannel;

final readonly class NotificationChannelRegistry
{
    /**
     * @param array<string, NotificationChannel> $channels
     */
    public function __construct(
        private array $channels,
    ) {
    }

    public function resolve(string $name): NotificationChannel
    {
        return $this->channels[$name] ?? throw new UnsupportedNotificationChannel($name);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->channels);
    }
}
