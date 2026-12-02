<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductionCycleRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->routeIs('admin.commodities.harvest-window')) {
            return [
                'harvest_start_days' => ['required_with:harvest_end_days', 'nullable', 'integer', 'between:0,36500'],
                'harvest_end_days' => ['required_with:harvest_start_days', 'nullable', 'integer', 'between:0,36500', 'gte:harvest_start_days'],
            ];
        }

        return [
            'target_kg' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'window_starts_on' => ['required_with:window_ends_on', 'nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'window_ends_on' => ['required_with:window_starts_on', 'nullable', 'date_format:Y-m-d', 'after_or_equal:window_starts_on', 'before_or_equal:9999-12-31'],
        ];
    }
}
