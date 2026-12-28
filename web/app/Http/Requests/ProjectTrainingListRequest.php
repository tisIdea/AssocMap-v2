<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProjectTrainingListRequest extends FormRequest
{
    public const STATUSES = ['Upcoming', 'Today', 'Past', 'Completed', 'Cancelled'];

    public function rules(): array
    {
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'];

        return [
            'q' => ['nullable', 'string', 'max:150', 'not_regex:/\x00/'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'from' => $date,
            'to' => $this->filled('from') ? [...$date, 'after_or_equal:from'] : $date,
            'page' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'training' => ['nullable', 'uuid'],
        ];
    }
}
