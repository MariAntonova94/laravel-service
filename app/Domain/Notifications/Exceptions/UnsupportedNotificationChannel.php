<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use DomainException;

final class UnsupportedNotificationChannel extends DomainException
{
    public function __construct(string $channel)
    {
        parent::__construct(sprintf('Notification channel "%s" is not registered.', $channel));
    }
}
