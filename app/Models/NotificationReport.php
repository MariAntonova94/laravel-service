<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Notifications\Enums\NotificationReportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $date_from
 * @property CarbonImmutable $date_to
 * @property NotificationReportStatus $status
 * @property CarbonImmutable|null $completed_at
 */
final class NotificationReport extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'date_from',
        'date_to',
        'status',
        'file_path',
        'last_error',
        'completed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'date_from' => 'immutable_date',
        'date_to' => 'immutable_date',
        'status' => NotificationReportStatus::class,
        'completed_at' => 'immutable_datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
