<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Exceptions\InvalidNotificationStateTransition;
use Carbon\CarbonImmutable;
use Database\Factories\NotificationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property NotificationStatus $status
 * @property CarbonImmutable|null $sent_at
 */
final class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory;

    use HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'message',
        'channel',
        'status',
        'attempts_count',
        'last_error',
        'sent_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => NotificationStatus::class,
        'attempts_count' => 'integer',
        'sent_at' => 'immutable_datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<NotificationAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationAttempt::class);
    }

    public function markAsSent(): void
    {
        if ($this->status === NotificationStatus::Sent) {
            return;
        }

        if ($this->status !== NotificationStatus::Processing) {
            throw new InvalidNotificationStateTransition(
                sprintf('Cannot mark notification %s as sent from status %s.', $this->id, $this->status->value)
            );
        }

        $this->forceFill([
            'status' => NotificationStatus::Sent,
            'last_error' => null,
            'sent_at' => now(),
        ])->save();
    }

    public function markAsError(string $message): void
    {
        if ($this->status === NotificationStatus::Sent) {
            throw new InvalidNotificationStateTransition(
                sprintf('Cannot mark sent notification %s as error.', $this->id)
            );
        }

        $this->forceFill([
            'status' => NotificationStatus::Error,
            'last_error' => $message,
        ])->save();
    }
}
