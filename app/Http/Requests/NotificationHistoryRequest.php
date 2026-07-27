<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Notifications\Enums\NotificationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class NotificationHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $channels = config('notifications.channels', []);
        $channelNames = is_array($channels) ? array_keys($channels) : [];

        return [
            'status' => ['sometimes', 'nullable', Rule::enum(NotificationStatus::class)],
            'channel' => ['sometimes', 'nullable', 'string', Rule::in($channelNames)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function status(): ?NotificationStatus
    {
        $value = $this->validated('status');

        return is_string($value) ? NotificationStatus::from($value) : null;
    }

    public function channel(): ?string
    {
        $value = $this->validated('channel');

        return is_string($value) ? $value : null;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}
