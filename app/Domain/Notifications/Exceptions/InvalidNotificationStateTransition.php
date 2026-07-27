<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use DomainException;

final class InvalidNotificationStateTransition extends DomainException
{
}
