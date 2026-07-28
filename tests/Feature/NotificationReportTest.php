<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use App\Jobs\GenerateNotificationReportJob;
use App\Models\Notification;
use App\Models\NotificationReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class NotificationReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_can_be_requested_generated_and_downloaded(): void
    {
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();

        Notification::factory()->for($user)->sent()->create([
            'channel' => 'email',
            'created_at' => '2026-07-10 12:00:00',
        ]);
        Notification::factory()->for($user)->failed()->create([
            'channel' => 'email',
            'created_at' => '2026-07-11 12:00:00',
        ]);
        Notification::factory()->for($user)->sent()->create([
            'channel' => 'telegram',
            'created_at' => '2026-07-12 12:00:00',
        ]);

        $response = $this->postJson('/api/users/'.$user->id.'/notification-reports', [
            'date_from' => '2026-07-01',
            'date_to' => '2026-07-31',
        ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.status', NotificationReportStatus::Processing->value);

        $reportId = (string) $response->json('data.id');

        $this->assertDatabaseHas('outbox_messages', [
            'type' => 'notification-report.created',
            'aggregate_id' => $reportId,
            'published_at' => null,
        ]);

        $this->artisan('notifications:publish-outbox')
            ->assertSuccessful();

        Queue::assertPushed(
            GenerateNotificationReportJob::class,
            fn (GenerateNotificationReportJob $job): bool => $job->reportId === $reportId
        );

        (new GenerateNotificationReportJob($reportId))->handle();

        $report = NotificationReport::query()->findOrFail($reportId);

        self::assertSame(NotificationReportStatus::Ready, $report->status);
        self::assertNotNull($report->file_path);
        Storage::disk('local')->assertExists($report->file_path);

        $csv = Storage::disk('local')->get($report->file_path);

        self::assertStringContainsString('email,2,1', $csv);
        self::assertStringContainsString('telegram,1,0', $csv);

        $this->get('/api/notification-reports/'.$reportId.'/download')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_report_failure_is_persisted(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $report = NotificationReport::query()->create([
            'user_id' => $user->id,
            'date_from' => CarbonImmutable::parse('2026-07-01'),
            'date_to' => CarbonImmutable::parse('2026-07-31'),
            'status' => NotificationReportStatus::Processing,
        ]);

        Storage::disk('local')->put('reports/'.$report->id.'.tmp', 'partial');

        $job = new GenerateNotificationReportJob($report->id);
        $job->failed(new RuntimeException('Disk unavailable.'));

        $report->refresh();

        self::assertSame(NotificationReportStatus::Error, $report->status);
        self::assertSame('Disk unavailable.', $report->last_error);
        Storage::disk('local')->assertMissing('reports/'.$report->id.'.tmp');
    }

    public function test_failed_callback_does_not_overwrite_ready_report(): void
    {
        Storage::fake('local');

        $report = NotificationReport::query()->create([
            'user_id' => User::factory()->create()->id,
            'date_from' => CarbonImmutable::parse('2026-07-01'),
            'date_to' => CarbonImmutable::parse('2026-07-31'),
            'status' => NotificationReportStatus::Ready,
            'file_path' => 'reports/already-ready.csv',
            'completed_at' => now(),
        ]);

        (new GenerateNotificationReportJob($report->id))->failed(
            new RuntimeException('Late duplicate failure.')
        );

        $report->refresh();

        self::assertSame(NotificationReportStatus::Ready, $report->status);
        self::assertSame('reports/already-ready.csv', $report->file_path);
        self::assertNull($report->last_error);
    }

    public function test_unfinished_report_cannot_be_downloaded(): void
    {
        $report = NotificationReport::query()->create([
            'user_id' => User::factory()->create()->id,
            'date_from' => CarbonImmutable::parse('2026-07-01'),
            'date_to' => CarbonImmutable::parse('2026-07-31'),
            'status' => NotificationReportStatus::Processing,
        ]);

        $this->get('/api/notification-reports/'.$report->id.'/download')
            ->assertConflict();
    }

    public function test_internal_report_error_is_not_exposed_by_api(): void
    {
        $report = NotificationReport::query()->create([
            'user_id' => User::factory()->create()->id,
            'date_from' => CarbonImmutable::parse('2026-07-01'),
            'date_to' => CarbonImmutable::parse('2026-07-31'),
            'status' => NotificationReportStatus::Error,
            'last_error' => 'Private filesystem path.',
        ]);

        $this->getJson('/api/notification-reports/'.$report->id)
            ->assertOk()
            ->assertJsonMissing(['last_error' => 'Private filesystem path.']);
    }
}
