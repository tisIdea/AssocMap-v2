<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProjectActivityRequest extends FormRequest
{
    public function rules(): array
    {
        $text = ['required', 'string', 'not_regex:/[\x00-\x1f\x7f]/'];
        $date = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()];

        return match ($this->route()->getActionMethod()) {
            'storeDelivery' => [
                'delivered_on' => $date,
                'item' => [...$text, 'max:150'],
                'quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
                'unit' => [...$text, 'max:50'],
            ],
            'storeTraining' => ['held_on' => $date, 'title' => [...$text, 'max:150']],
            'storeAttendance' => [
                'membership_ids' => ['required', 'array', 'list', 'max:1000'],
                'membership_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            ],
            'reportIssue' => ['description' => ['required', 'string', 'max:4000', 'not_regex:/\x00/']],
            'resolveIssue' => ['resolution' => ['required', 'string', 'max:4000', 'not_regex:/\x00/']],
        };
    }
}
