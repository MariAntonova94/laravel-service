<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use App\Domain\Notifications\Services\CreateNotificationReportService;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateNotificationReportRequest;
use App\Http\Resources\NotificationReportResource;
use App\Models\NotificationReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class NotificationReportController extends Controller
{
    public function store(
        User $user,
        GenerateNotificationReportRequest $request,
        CreateNotificationReportService $service,
    ): JsonResponse {
        $report = $service->create(
            $user,
            $request->dateFrom(),
            $request->dateTo(),
        );

        return response()->json([
            'data' => (new NotificationReportResource($report))->resolve($request),
        ], Response::HTTP_ACCEPTED);
    }

    public function show(NotificationReport $notificationReport): NotificationReportResource
    {
        return new NotificationReportResource($notificationReport);
    }

    public function download(NotificationReport $notificationReport): StreamedResponse
    {
        abort_unless(
            $notificationReport->status === NotificationReportStatus::Ready,
            Response::HTTP_CONFLICT,
            'Report is not ready.'
        );

        abort_unless(
            is_string($notificationReport->file_path)
                && Storage::disk('local')->exists($notificationReport->file_path),
            Response::HTTP_NOT_FOUND,
            'Report file was not found.'
        );

        return Storage::disk('local')->download(
            $notificationReport->file_path,
            sprintf('notifications-%s.csv', $notificationReport->id),
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }
}
