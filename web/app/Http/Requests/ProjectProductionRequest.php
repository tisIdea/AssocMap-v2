<?php

namespace App\Http\Requests;

use App\Models\ProjectFundingSource;
use App\Services\Project\ProductionOperation;
use App\Services\Project\UnitDimensions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ProjectProductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        $project = $this->route('project');
        abort_if($project->archived_at !== null || $actor->cannot('view', $project), 404);

        return $actor->can(match ($this->route()->getActionMethod()) {
            'dimensions' => 'inspectUnit',
            'preview' => $this->input('mode') === 'register' ? 'registerExistingCycle' : 'recordStocking',
            'stock' => 'recordStocking',
            'register' => 'registerExistingCycle',
            'adjust' => 'adjustCycle',
            default => 'correctEntry',
        }, $project);
    }

    public function rules(): array
    {
        $text = ['string', 'max:2000', 'not_regex:/\x00/'];
        $reason = ['required', ...$text];
        $whole = ['integer', 'regex:/\A[1-9][0-9]*\z/'];
        $kg = ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:9999999999999.999'];
        $start = [
            'stocked_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'stocked_count' => ['required', ...$whole],
            'notes' => $reason,
            'kg' => $kg,
            'investment_id' => ['nullable', 'uuid'],
        ];
        $plan = [
            'survival_fraction' => ['nullable', 'numeric', 'decimal:0,6', 'gt:0', 'max:1'],
            'expected_kg_each' => ['nullable', 'numeric', 'decimal:0,6', 'gt:0', 'max:99999999.999999'],
            'culture_duration_days' => ['nullable', ...$whole, 'max:2147483647'],
        ];
        $fields = match ($this->route()->getActionMethod()) {
            'dimensions' => UnitDimensions::rules(true) + ['confirmed_on' => ['required', 'date_format:Y-m-d']],
            'preview' => ['unit_id' => ['required', 'uuid'], 'mode' => ['required', 'in:stock,register'],
                'input_id' => ['required_if:mode,stock', 'nullable', 'uuid'], 'stocked_on' => $start['stocked_on'],
                'stocked_count' => ['nullable', ...$whole], 'kg' => $kg],
            'stock' => $start + [
                'input_id' => ['required', 'uuid'],
                'fallback_reason' => ['nullable', ...$text],
                'fo_unavailable_reason' => ['nullable', ...$text],
            ],
            'register' => $start + [
                'input_id' => ['nullable', 'uuid'],
                'funding_source' => ['required', Rule::enum(ProjectFundingSource::class)],
            ],
            'correct' => ['stocked_count' => ['required', ...$whole], 'kg' => $kg, 'reason' => $reason],
            'void' => ['reason' => $reason],
            'saveDefaults' => array_map(fn (array $rules) => ['present', ...$rules], $plan),
            'adjust' => $plan + ['reason' => $reason],
        };

        return $this->route()->getActionMethod() === 'preview' ? $fields : $fields + ['operation_key' => ['required', 'uuid']];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff_key($validator->getData(), $this->rules()) as $field => $value) {
                $validator->errors()->add($field, 'This field is not accepted for this action.');
            }
        }];
    }

    public function operation(): ProductionOperation
    {
        $values = array_filter($this->safe()->except('operation_key'), fn ($value) => $value !== null);
        $target = $this->route('unit') ?? $this->route('cycle');

        return new ProductionOperation(mb_strtolower($this->validated('operation_key')), $this->route()->getActionMethod(),
            ['target' => $target?->getKey()] + array_map(fn ($value) => (string) $value, $values));
    }
}
