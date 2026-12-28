<?php

namespace App\Http\Requests;

use App\Services\TrainingCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'association' => ['nullable', 'uuid'],
            'project' => ['nullable', 'uuid'],
            'training' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::in(['all', ...array_keys(TrainingCalendar::TYPES)])],
            'view' => ['nullable', 'in:month,week'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ];
    }
}
