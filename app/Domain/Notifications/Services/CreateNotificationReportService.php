<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use App\Models\NotificationReport;
use App\Models\OutboxMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CreateNotificationReportService
{
    public function create(
        User $user,
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
    ): NotificationReport {
        return DB::transaction(function () use ($user, $dateFrom, $dateTo): NotificationReport {
            $report = NotificationReport::query()->create([
                'user_id' => $user->id,
                'date_from' => $dateFrom->startOfDay(),
                'date_to' => $dateTo->startOfDay(),
                'status' => NotificationReportStatus::Processing,
            ]);

            OutboxMessage::query()->create([
                'type' => OutboxMessage::TYPE_NOTIFICATION_REPORT_CREATED,
                'aggregate_id' => $report->id,
                'payload' => [
                    'report_id' => $report->id,
                ],
                'available_at' => now(),
                'attempts_count' => 0,
            ]);

            return $report;
        });
    }
}
