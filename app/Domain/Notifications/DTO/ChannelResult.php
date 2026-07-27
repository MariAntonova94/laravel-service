<?php

declare(strict_types=1);

namespace App\Domain\Notifications\DTO;

final readonly class ChannelResult
{
    public function __construct(
        public string $providerMessageId,
    ) {
    }
}
