<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectInputReceiptRequest extends FormRequest
{
    public function rules(): array
    {
        $proof = [
            'photos' => ['sometimes', 'array', 'list', 'max:5'],
            'photos.*' => ['bail', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
        if ($this->route()->getActionMethod() === 'submit') {
            return $proof + [
                'receiver_name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
                'receipt_key' => ['required', 'uuid'],
            ];
        }

        return [
            'quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'delivered_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'submission_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'cycle_selection' => ['nullable', Rule::when($this->input('cycle_selection') !== 'new', ['integer', 'min:1'])],
        ] + ($this->isMethod('POST') ? ['photos' => ['prohibited']] : $proof);
    }

    public function messages(): array
    {
        return [
            'photos.max' => 'A receipt can have up to five proof photos.',
            'photos.*.image' => 'Each proof photo must be a JPEG, PNG, or WebP image.',
            'photos.*.mimes' => 'Each proof photo must be a JPEG, PNG, or WebP image.',
            'photos.*.max' => 'Each proof photo must be 5 MB or smaller.',
        ];
    }
}
