<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('notifications:publish-outbox --limit=100')
    ->everyMinute()
    ->withoutOverlapping();
