<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectHarvestUseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'used_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'quantity_used' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'purpose' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
        ];
    }
}
