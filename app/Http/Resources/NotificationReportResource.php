<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use App\Models\NotificationReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationReport */
final class NotificationReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'date_from' => $this->date_from->toDateString(),
            'date_to' => $this->date_to->toDateString(),
            'status' => $this->status->value,
            'last_error' => $this->last_error,
            'download_url' => $this->when(
                $this->status === NotificationReportStatus::Ready,
                fn (): string => route('notification-reports.download', $this->resource)
            ),
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
