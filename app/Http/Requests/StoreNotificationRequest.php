<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreNotificationRequest extends FormRequest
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
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'message' => ['required', 'string', 'max:500'],
            'channel' => ['required', 'string', Rule::in($channelNames)],
        ];
    }

    public function userId(): int
    {
        return (int) $this->validated('user_id');
    }

    public function message(): string
    {
        return (string) $this->validated('message');
    }

    public function channel(): string
    {
        return (string) $this->validated('channel');
    }
}
