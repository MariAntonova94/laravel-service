<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class OutboxMessage extends Model
{
    use HasUuids;

    public const TYPE_NOTIFICATION_CREATED = 'notification.created';

    public const TYPE_NOTIFICATION_REPORT_CREATED = 'notification-report.created';

    /** @var list<string> */
    protected $fillable = [
        'type',
        'aggregate_id',
        'payload',
        'available_at',
        'published_at',
        'attempts_count',
        'last_error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'attempts_count' => 'integer',
        ];
    }
}
