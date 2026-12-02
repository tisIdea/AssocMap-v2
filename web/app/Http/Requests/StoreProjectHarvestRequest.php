<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectHarvestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'cycle_id' => ['nullable', 'integer', 'min:1'],
            'harvest_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'unit' => ['bail', 'required', 'string', 'max:50', 'regex:/\S/u', 'not_regex:/[\x00-\x1F\x7F]/'],
            'remarks' => ['nullable', 'string', 'max:4000', 'not_regex:/\x00/'],
        ];
    }
}
