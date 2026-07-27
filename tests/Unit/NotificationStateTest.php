<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Exceptions\InvalidNotificationStateTransition;
use App\Models\Notification;
use PHPUnit\Framework\TestCase;

final class NotificationStateTest extends TestCase
{
    public function test_sent_notification_cannot_be_marked_as_error(): void
    {
        $notification = new Notification();
        $notification->id = 'test-id';
        $notification->status = NotificationStatus::Sent;

        $this->expectException(InvalidNotificationStateTransition::class);

        $notification->markAsError('Late failure.');
    }
}
