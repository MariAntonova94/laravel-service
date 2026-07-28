<?php

declare(strict_types=1);

use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api')->group(function (): void {
    Route::post('/notifications', [NotificationController::class, 'store'])
        ->name('notifications.store');
    Route::get('/notifications/{notification}', [NotificationController::class, 'show'])
        ->name('notifications.show');

    Route::get('/users/{user}/notifications', [NotificationController::class, 'index'])
        ->name('users.notifications.index');

    Route::post('/users/{user}/notification-reports', [NotificationReportController::class, 'store'])
        ->name('users.notification-reports.store');
    Route::get('/notification-reports/{notificationReport}', [NotificationReportController::class, 'show'])
        ->name('notification-reports.show');
    Route::get('/notification-reports/{notificationReport}/download', [NotificationReportController::class, 'download'])
        ->name('notification-reports.download');
});
