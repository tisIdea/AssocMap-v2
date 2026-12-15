<?php

namespace App\Http\Requests;

use App\Services\StockingMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectActivityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (in_array($this->route()->getActionMethod(), ['storeDelivery', 'updateDelivery'], true) && $this->has('stock_type')) {
            $this->merge(['stock_type' => StockingMaterial::formValue($this->input('stock_type'))]);
        }
    }

    public function rules(): array
    {
        $text = ['required', 'string', 'not_regex:/[\x00-\x1f\x7f]/'];
        $note = ['string', 'max:4000', 'not_regex:/\x00/'];
        $date = ['bail', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'];
        $completed = ! $this->filled('status') || $this->input('status') === 'completed';
        $actual = [...$date, $completed ? 'required' : 'prohibited', 'nullable', 'before_or_equal:'.now('Asia/Manila')->toDateString()];
        $schedule = [
            'status' => ['sometimes', 'required', 'in:scheduled,completed,cancelled'],
            'scheduled_on' => [...$date, $completed ? 'nullable' : 'required', 'before_or_equal:9999-12-31'],
            'location' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1f\x7f]/'],
            'is_required' => ['sometimes', 'required', 'boolean'],
        ];

        return match ($this->route()->getActionMethod()) {
            'storeDelivery', 'updateDelivery' => $schedule + [
                'delivered_on' => $actual,
                'item' => [...$text, 'max:150'],
                'quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
                'unit' => [...$text, 'max:50'],
                'stock_type' => ['nullable', Rule::enum(StockingMaterial::class)],
                'site_id' => ['nullable', 'integer', 'min:1'],
                'input_plan' => ['sometimes', 'boolean', Rule::prohibitedIf($completed)],
                'cycle_selection' => [
                    'nullable',
                    Rule::prohibitedIf(! $completed || ! $this->filled('stock_type')),
                    Rule::when($this->input('cycle_selection') !== 'new', ['integer', 'min:1']),
                ],
                'receipt_key' => [
                    $this->route()->getActionMethod() === 'storeDelivery' && $completed ? 'required_with:stock_type' : 'nullable',
                    'nullable', 'uuid',
                ],
            ],
            'storeTraining', 'updateTraining' => $schedule + ['held_on' => $actual, 'title' => [...$text, 'max:150']],
            'storeAttendance' => [
                'membership_ids' => ['required', 'array', 'list', 'max:1000'],
                'membership_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            ],
            'reportIssue', 'logIssue' => ['title' => [...$text, 'max:150'], 'description' => ['required', ...$note]],
            'reviewIssue' => [
                'status' => ['required', 'in:logged,duplicate,dismissed'],
                'issue_id' => ['required_if:status,duplicate', 'exclude_unless:status,duplicate', 'integer', 'min:1'],
                'review_reason' => ['required_if:status,dismissed', 'nullable', ...$note],
            ],
            'investigateIssue' => ['corrective_action' => ['required', ...$note]],
            'resolveIssue' => ['resolution' => ['required', ...$note], 'corrective_action' => ['nullable', ...$note]],
        };
    }

    public function messages(): array
    {
        return [
            'stock_type.enum' => 'Select fingerlings or seaweed propagules as the stocking material.',
            'cycle_selection.prohibited' => 'Production cycles apply to confirmed deliveries of fingerlings or seaweed propagules.',
            'cycle_selection.integer' => 'Choose to start a new cycle or select an existing cycle.',
            'cycle_selection.min' => 'Choose to start a new cycle or select an existing cycle.',
        ];
    }
}
