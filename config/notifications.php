<?php

declare(strict_types=1);

use App\Domain\Notifications\Channels\EmailChannel;
use App\Domain\Notifications\Channels\TelegramChannel;

return [
    /*
    |--------------------------------------------------------------------------
    | Каналы доставки
    |--------------------------------------------------------------------------
    |
    | Для добавления нового канала достаточно создать класс, реализующий
    | NotificationChannel, и зарегистрировать его здесь. Sender и Job менять
    | не потребуется.
    |
    */
    'channels' => [
        'email' => EmailChannel::class,
        'telegram' => TelegramChannel::class,
    ],
    'delivery' => [
        'tries' => 3,
        'backoff_seconds' => [10, 60, 300],
        'timeout_seconds' => 30,
    ],
    'outbox' => [
        'retry_delay_seconds' => 60,
    ],
];
