<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class GenerateNotificationReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function dateFrom(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('date_from'));
    }

    public function dateTo(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('date_to'));
    }
}
