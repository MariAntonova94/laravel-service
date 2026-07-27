<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Notifications\Contracts\NotificationChannel;
use App\Domain\Notifications\DTO\ChannelResult;
use App\Domain\Notifications\Exceptions\UnsupportedNotificationChannel;
use App\Domain\Notifications\Services\NotificationChannelRegistry;
use App\Models\Notification;
use PHPUnit\Framework\TestCase;

final class NotificationChannelRegistryTest extends TestCase
{
    public function test_registered_channel_can_be_resolved(): void
    {
        $channel = new class implements NotificationChannel
        {
            public function send(Notification $notification): ChannelResult
            {
                return new ChannelResult('test');
            }
        };

        $registry = new NotificationChannelRegistry(['email' => $channel]);

        self::assertSame($channel, $registry->resolve('email'));
        self::assertSame(['email'], $registry->names());
    }

    public function test_unknown_channel_is_rejected(): void
    {
        $registry = new NotificationChannelRegistry([]);

        $this->expectException(UnsupportedNotificationChannel::class);

        $registry->resolve('sms');
    }
}
