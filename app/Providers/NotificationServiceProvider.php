<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Notifications\Contracts\NotificationChannel;
use App\Domain\Notifications\Services\NotificationChannelRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            NotificationChannelRegistry::class,
            function (Application $app): NotificationChannelRegistry {
                $configuredChannels = config('notifications.channels');

                if (! is_array($configuredChannels)) {
                    throw new LogicException('Configuration notifications.channels must be an array.');
                }

                $channels = [];

                foreach ($configuredChannels as $name => $channelClass) {
                    if (! is_string($name) || ! is_string($channelClass)) {
                        throw new LogicException('Every notification channel must have a string name and class.');
                    }

                    if (! is_a($channelClass, NotificationChannel::class, true)) {
                        throw new LogicException(
                            sprintf('%s must implement %s.', $channelClass, NotificationChannel::class)
                        );
                    }

                    $channel = $app->make($channelClass);

                    if (! $channel instanceof NotificationChannel) {
                        throw new LogicException(sprintf('Unable to resolve channel %s.', $name));
                    }

                    $channels[$name] = $channel;
                }

                return new NotificationChannelRegistry($channels);
            }
        );
    }
}
