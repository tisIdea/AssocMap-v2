<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectHarvestSaleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'sale_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'quantity_sold' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'unit_price' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
        ];
    }
}
