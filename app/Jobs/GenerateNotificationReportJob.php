<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Models\NotificationReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class GenerateNotificationReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly string $reportId,
    ) {
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(): void
    {
        $report = NotificationReport::query()->findOrFail($this->reportId);

        if ($report->status !== NotificationReportStatus::Processing) {
            return;
        }

        $temporaryPath = $this->temporaryPath();
        $finalPath = $this->finalPath();

        try {
            Storage::disk('local')->makeDirectory('reports');

            $rows = DB::table('notifications')
                ->select('channel')
                ->selectRaw('COUNT(*) AS total_count')
                ->selectRaw(
                    'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS error_count',
                    [NotificationStatus::Error->value]
                )
                ->where('user_id', $report->user_id)
                ->whereBetween('created_at', [
                    $report->date_from->startOfDay(),
                    $report->date_to->endOfDay(),
                ])
                ->groupBy('channel')
                ->get();

            /** @var array<string, array{total_count: int, error_count: int}> $statistics */
            $statistics = [];

            foreach ($rows as $row) {
                $statistics[(string) $row->channel] = [
                    'total_count' => (int) $row->total_count,
                    'error_count' => (int) $row->error_count,
                ];
            }

            $configuredChannels = config('notifications.channels', []);

            if (is_array($configuredChannels)) {
                foreach (array_keys($configuredChannels) as $channel) {
                    if (is_string($channel)) {
                        $statistics[$channel] ??= [
                            'total_count' => 0,
                            'error_count' => 0,
                        ];
                    }
                }
            }

            ksort($statistics);

            $handle = fopen(Storage::disk('local')->path($temporaryPath), 'wb');

            if ($handle === false) {
                throw new RuntimeException('Unable to open temporary report file.');
            }

            try {
                fputcsv($handle, ['channel', 'total_count', 'error_count'], ',', '"', '');

                foreach ($statistics as $channel => $values) {
                    fputcsv(
                        $handle,
                        [$channel, $values['total_count'], $values['error_count']],
                        ',',
                        '"',
                        ''
                    );
                }
            } finally {
                fclose($handle);
            }

            if (Storage::disk('local')->exists($finalPath)) {
                Storage::disk('local')->delete($finalPath);
            }

            Storage::disk('local')->move($temporaryPath, $finalPath);

            $report->forceFill([
                'status' => NotificationReportStatus::Ready,
                'file_path' => $finalPath,
                'last_error' => null,
                'completed_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($temporaryPath);

            $report->forceFill([
                'last_error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Storage::disk('local')->delete($this->temporaryPath());

        $report = NotificationReport::query()->find($this->reportId);

        if ($report === null || $report->status === NotificationReportStatus::Ready) {
            return;
        }

        $report->forceFill([
            'status' => NotificationReportStatus::Error,
            'last_error' => $exception?->getMessage() ?? 'Unknown report generation error.',
        ])->save();
    }

    private function temporaryPath(): string
    {
        return 'reports/'.$this->reportId.'.tmp';
    }

    private function finalPath(): string
    {
        return 'reports/'.$this->reportId.'.csv';
    }
}
