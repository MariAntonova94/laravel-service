<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\Services\OutboxPublisher;
use Illuminate\Console\Command;

final class PublishNotificationOutbox extends Command
{
    protected $signature = 'notifications:publish-outbox {--limit=100 : Maximum number of messages per run}';

    protected $description = 'Publish pending notification outbox messages to the queue';

    public function handle(OutboxPublisher $publisher): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $handled = $publisher->publishPending($limit);

        $this->info(sprintf('Handled outbox messages: %d', $handled));

        return self::SUCCESS;
    }
}
